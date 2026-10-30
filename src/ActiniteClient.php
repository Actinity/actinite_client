<?php

namespace Actinity\ActiniteClient;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;
use LogicException;

class ActiniteClient
{
    private array $apiNodes = [];

    public function __construct(public readonly string $locale) {}

    public static function init(string $locale): self
    {
        return new self($locale);
    }

    public static function strtoid(string $id): int
    {
        if (! preg_match('/\A[0-9A-Za-z]+\z/', $id)) {
            throw new InvalidArgumentException('Node IDs must be base-62 strings.');
        }

        return gmp_intval(gmp_init($id, 62));
    }

    public static function idtostr(int $id): string
    {
        return gmp_strval(gmp_init($id, 10), 62);
    }

    public function nodes(): NodeQuery
    {
        if (config('actinite.mode') === 'api') {
            throw new LogicException('Fluent node queries require database mode.');
        }

        return new NodeQuery($this);
    }

    public function byId(string $id): ?Node
    {
        return config('actinite.mode') === 'api'
            ? $this->apiNode('parent', $id)
            : $this->nodes()->whereId($id)->first();
    }

    public function byRef(string $ref): ?Node
    {
        return config('actinite.mode') === 'api'
            ? $this->apiNode('parentref', $ref)
            : $this->nodes()->whereRef($ref)->first();
    }

    /**
     * @internal
     *
     * @return Collection<int, Node>
     */
    public function hydrate(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $ids = $rows->pluck('id');
        $content = DB::table('ac_published_content')
            ->whereIn('node_id', $ids)->where('locale', $this->locale)
            ->get()->groupBy('node_id');

        // Preserve relationship names with no published targets, but never expose
        // unpublished IDs. This snapshot is separate from loaded Node collections.
        $relationships = DB::table('ac_published_relations as edge')
            ->leftJoin('ac_published_locales as publication', function ($join) {
                $join->on('publication.node_id', '=', 'edge.r_to')->where('publication.locale', $this->locale);
            })
            ->whereIn('edge.r_from', $ids)
            ->orderBy('edge.r_name')->orderBy('edge.r_order')->orderBy('edge.r_to')
            ->select('edge.r_from', 'edge.r_name', 'edge.r_to', 'publication.node_id as published_target')
            ->get()->groupBy('r_from');

        return $rows->map(function ($row) use ($content, $relationships) {
            $relationIds = [];
            foreach ($relationships->get($row->id, collect()) as $edge) {
                $relationIds[$edge->r_name] ??= [];
                if ($edge->published_target !== null) {
                    $relationIds[$edge->r_name][] = self::idtostr($edge->r_to);
                }
            }

            return new Node(
                $this,
                self::idtostr($row->id),
                $row->_definition,
                $row->_ref,
                $content->get($row->id, collect())->pluck('content', 'field')->all(),
                $relationIds,
            );
        })->values();
    }

    /** @internal */
    public function preload(Collection $nodes, array $paths): void
    {
        $tree = [];
        foreach ($paths as $path) {
            $branch = &$tree;
            foreach (Slug::path($path) as $name) {
                $branch[$name] ??= [];
                $branch = &$branch[$name];
            }
            unset($branch);
        }

        $this->preloadTree($nodes, $tree);
    }

    private function preloadTree(Collection $nodes, array $tree): void
    {
        if ($nodes->isEmpty() || $tree === []) {
            return;
        }

        $ids = $nodes->map(fn (Node $node) => self::strtoid($node->id))->unique()->all();
        foreach ($tree as $name => $children) {
            $edges = DB::table('ac_published_relations as edge')
                ->join('ac_published_locales as publication', 'publication.node_id', '=', 'edge.r_from')
                ->where('publication.locale', $this->locale)
                ->whereIn('edge.r_from', $ids)->where('edge.r_name', $name)
                ->orderBy('edge.r_order')->orderBy('edge.r_to')
                ->get(['edge.r_from', 'edge.r_to']);

            $targets = $edges->isEmpty() ? collect() : $this->nodes()
                ->whereIds($edges->pluck('r_to')->unique()->map(fn ($id) => self::idtostr($id))->all())
                ->get()->keyBy('id');
            $bySource = $edges->groupBy('r_from');

            foreach ($nodes as $node) {
                $related = $bySource->get(self::strtoid($node->id), collect())
                    ->map(fn ($edge) => $targets->get(self::idtostr($edge->r_to)))
                    ->filter()->values();
                $node->setLoadedRelation((string) $name, $related);
            }

            $this->preloadTree($targets->values(), $children);
        }
    }

    // API-mode direct lookups remain separate from the database query builder.
    private function apiNode(string $key, string $identifier): ?Node
    {
        $target = $this->findApiNode($key, $identifier);
        if ($target === null) {
            $query = 'content?'.http_build_query(['locale' => $this->locale, $key => $identifier]);
            $hash = sha1($query);
            $nodes = cache()->remember('cms:'.$hash, $this->cacheExpiry(), function () use ($query, $hash) {
                $response = Http::get(config('actinite.host').'/api/'.config('actinite.branch').'/'.$query)->json('nodes');
                Redis::lpush('cms:cachekeys', 'cms:'.$hash);

                return $response;
            });
            foreach ($nodes as $node) {
                $this->apiNodes[$node['id']] = $node;
            }
            $target = $this->findApiNode($key, $identifier);
        }

        if ($target === null) {
            return null;
        }

        return new Node(
            $this, $target['id'], $target['_definition'], $target['_ref'] ?? null,
            array_filter($target, fn ($name) => $name !== 'id' && ! str_starts_with((string) $name, '_'), ARRAY_FILTER_USE_KEY),
            $target['_relations'] ?? [], apiMode: true,
            systemFields: array_filter(Arr::except($target, ['_definition', '_ref', '_relations']), fn ($name) => str_starts_with((string) $name, '_'), ARRAY_FILTER_USE_KEY),
        );
    }

    private function findApiNode(string $key, string $identifier): ?array
    {
        return $key === 'parent'
            ? ($this->apiNodes[$identifier] ?? null)
            : collect($this->apiNodes)->firstWhere('_ref', $identifier);
    }

    private function cacheExpiry()
    {
        return match (app()->environment()) {
            'local' => now()->addSeconds(10),
            'stage' => now()->addMinutes(5),
            default => now()->addMinutes(30),
        };
    }
}
