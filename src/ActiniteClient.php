<?php

namespace Actinity\ActiniteClient;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

    public function query(string $query): ActiniteQuery
    {
        parse_str($query, $params);

        $query = new ActiniteQuery($this->locale);
        $query->setParams($params);

        return $query;
    }

    public function byId(string|int $identifier): ?Node
    {
        $intId = is_int($identifier) ? $identifier : self::strtoid($identifier);

        $target = $this->nodes->get($intId);

        if(!$target) {
            $this->load($intId);
            $target = $this->nodes->get($intId);
        }

        return new Node($target,$this);
    }

    public function byRef(string $identifier): ?Node
    {
        $target = $this->nodes->where('_ref',$identifier)->first();

        if(!$target) {
            $node = DB::table('ac_published_nodes')->where('_ref',$identifier)->first();
            if(!$node) {
                return null;
            }
            $this->load($node->id);
            $target = $this->nodes->where('_ref',$identifier)->first();
        }

        return new Node($target,$this);
    }

    private function load(int $nodeId)
    {
        $relations = DB::table('ac_published_relations')
            ->where('r_from',$nodeId)
            ->get();

        $relations = $relations->merge(DB::table('ac_published_relations')
            ->whereIn('r_from',$relations->pluck('r_to'))->get()
        );

        $nodes = DB::table('ac_published_nodes')
            ->whereIn('id',$relations->pluck('r_to')->merge([$nodeId])->unique())
            ->get();

        $content = DB::table('ac_published_content')
            ->where('locale',$this->locale)
            ->whereIn('node_id',$nodes->pluck('id'))
            ->get();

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

            $this->nodes->put($node->id,$data);
        }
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
}
