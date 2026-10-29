<?php

namespace Actinity\ActiniteClient;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class ActiniteClient
{
    public static function strtoid(string $id): int
    {
        return gmp_intval(gmp_init($id, 62));
    }

    public static function idtostr(int $id): string
    {
        return gmp_strval(gmp_init($id, 10), 62);
    }

    private Collection $nodes;

    public function __construct(private string $locale) {
        $this->nodes = collect();
    }

    public static function init(string $locale): self
    {
        return new self($locale);
    }

    public function byId(string $identifier): ?Node
    {
        $target = $this->nodes->get($identifier);

        if(!$target) {
            if(config('actinite.mode') === 'api') {
                $this->loadFromApi('parent',$identifier);
            } else {
                $this->load($identifier);
            }
            $target = $this->nodes->get($identifier);

            if(!$target) {
                $target = new MissingNode();
                $this->nodes->put($identifier,$target);
            }
        }

        if($target instanceof MissingNode) {
            return null;
        }

        return new Node($target,$this);
    }

    public function byRef(string $identifier): ?Node
    {
        $target = $this->nodes->where('_ref',$identifier)->first();

        if(!$target) {

            if(config('actinite.mode') === 'api') {
                $this->loadFromApi('parentref',$identifier);
            } else {
                $node = $this->publishedNodes()->where('ac_published_nodes._ref',$identifier)->first();
                if(!$node) {
                    return null;
                }
                $this->load($node->id);
            }

            $target = $this->nodes->where('_ref',$identifier)->first();
        }

        return new Node($target,$this);
    }

    private function load(string|int $nodeId)
    {
        $intId = is_int($nodeId) ? $nodeId : static::strtoid($nodeId);

        // Both lookup paths must use decimal IDs: a base-62 ID can also look numeric.
        $query = "db3:content?locale={$this->locale}&id={$intId}";
        $hash = sha1($query);

        $nodes = cache()->remember('cms:'.$hash,$this->cacheExpiry(),function() use ($intId,$hash) {

            $relations = DB::table('ac_published_relations')
                ->where('r_from',$intId)
                ->get();

            $relations = $relations->merge(DB::table('ac_published_relations')
                ->whereIn('r_from',$relations->pluck('r_to'))->get()
            );

            $nodes = $this->publishedNodes()
                ->whereIn('ac_published_nodes.id',$relations->pluck('r_to')->merge([$intId])->unique())
                ->get();

            $content = DB::table('ac_published_content')
                ->where('locale',$this->locale)
                ->whereIn('node_id',$nodes->pluck('id'))
                ->get();

            $response = [];

            foreach($nodes as $node) {

                $id = self::idtostr($node->id);

                $data = [
                    'id' => $id,
                    '_definition' => $node->_definition,
                    '_ref' => $node->_ref,
                    ...$content->where('node_id', $node->id)->reduce(fn ($carry, $item) => [...$carry, $item->field => $item->content], []),
                    '_relations' => $relations->where('r_from', $node->id)
                        ->sortBy('r_order')
                        ->reduce(fn ($carry, $item) => [
                            ...$carry,
                            $item->r_name => [...($carry[$item->r_name] ?? []), self::idtostr($item->r_to)],
                        ], []),
                ];

                $response[] = $data;
            }

            Redis::lpush('cms:cachekeys','cms:'.$hash);
            return $response;
        });

        foreach($nodes as $node) {
            $this->nodes->put($node['id'],$node);
        }
    }


    private function publishedNodes(): Builder
    {
        return DB::table('ac_published_nodes')
            ->join('ac_published_locales', 'ac_published_locales.node_id', '=', 'ac_published_nodes.id')
            ->where('ac_published_locales.locale', $this->locale)
            ->select('ac_published_nodes.*');
    }

    public function reverseRelation(string $r_slug, string $r_to): Collection
    {
        $response = collect();
        foreach($this->nodes as $node) {
            if($related = Arr::get($node,'_relations.'.$r_slug)) {
                if(in_array($r_to,$related)) {
                    $response[] = new Node($node,$this);
                }
            }
        }

        return $response;
    }

    private function loadFromApi(string $key, string $identifier): void
    {
        $query = "content?locale={$this->locale}&{$key}={$identifier}";
        $hash = sha1($query);

        $data = cache()->remember('cms:'.$hash,$this->cacheExpiry(),function() use ($query,$hash) {
            $response = Http::get(config('actinite.host').'/api/'.config('actinite.branch').'/'.$query)->json('nodes');

            Redis::lpush('cms:cachekeys','cms:'.$hash);
            return $response;
        });

        foreach($data as $node) {
            $this->nodes->put($node['id'],$node);
        }

    }

    public function query(string $query): ActiniteQuery
    {
        parse_str($query,$params);

        $query = new ActiniteQuery($this->locale);
        $query->setParams($params);

        return $query;
    }

    private function cacheExpiry() {
        return match(app()->environment()) {
            'local' => now()->addSeconds(10),
            'stage' => now()->addMinutes(5),
            default => now()->addMinutes(30),
        };
    }
}
