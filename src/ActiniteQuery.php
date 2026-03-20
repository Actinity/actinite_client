<?php

namespace Actinity\ActiniteClient;

use Actinity\ActiniteClient\Services\BorkService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActiniteQuery
{
    private $nodes;

    private $loaded = false;

    private $locale = 'en_US';

    private $params = [];

    private $where = [];

    private $whereIn = [];

    public function __construct(string $locale)
    {
        $this->locale = $locale;
    }

    public function setParams(array $params)
    {
        $this->params = $params;
    }

    public function collect(): Collection
    {
        $this->loadIfNotLoaded();

        return collect($this->nodes);
    }

    public function contentWhereIn(string $field, array $values): ActiniteQuery
    {
        $this->whereIn[] = [
            'field' => $field,
            'values' => $values,
        ];

        return $this;
    }

    public function contentWhere($field, $operator, $value = null): ActiniteQuery
    {
        $this->where[] = [
            'field' => $field,
            'operator' => $value ? $operator : '=',
            'value' => $value ? $value : $operator,
        ];

        return $this;
    }

    public function first()
    {
        $this->loadIfNotLoaded();

        return $this->nodes[0] ?? null;
    }

    private function query()
    {
        $nodes = Node::query();

        $excludeFlags = config('actinite.exclude_flags', []);
        if (count($excludeFlags)) {
            $nodes->leftJoin('ac_published_flags', function ($join) use ($excludeFlags) {
                $join->on('ac_published_flags.node_id', '=', 'ac_published_nodes.id')
                    ->whereIn('ac_published_flags.flag', $excludeFlags);
            })->whereNull('ac_published_flags.node_id');
        }

        $nodes->join('ac_published_locales', 'ac_published_locales.node_id', '=', 'ac_published_nodes.id')
            ->where('ac_published_locales.locale', $this->locale)
            ->select('ac_published_nodes.*');

        if ($this->params['relatedTo'] ?? false) {
            [$target, $relationName] = explode('|', $this->params['relatedTo']);
            $nodes->join('ac_published_relations', 'r_to', '=', 'ac_published_nodes.id')
                ->where('r_from', '=', $target)
                ->where('r_name', $relationName);
        }

        if ($this->params['relatedFrom'] ?? false) {
            [$target, $relationName] = explode('|', $this->params['relatedFrom']);
            foreach (explode(',', $target) as $index => $tag) {
                $ri = 'r'.$index;
                $nodes->join(DB::raw("ac_published_relations as {$ri}"), "{$ri}.r_from", '=', 'ac_published_nodes.id')
                    ->where($ri.'.r_to', '=', $tag)
                    ->where($ri.'.r_name', $relationName);
            }
        }

        if ($this->params['id'] ?? false) {
            $nodes->where('ac_published_nodes.id', $this->params['id']);
        }

        if ($this->params['ref'] ?? false) {
            $nodes->where('ac_published_nodes._ref', $this->params['ref']);
        }

        if ($this->params['in'] ?? false) {
            $nodes->whereIn('ac_published_nodes.id', explode(',', $this->params['in']));
        }

        if ($this->params['parent'] ?? false) {
            $nodes->where('parent_id', $this->params['parent']);
        }

        if ($this->params['definition'] ?? false) {
            $nodes->whereIn('_definition', (new ActiniteDefinitions)->mergeDescendants(explode('|', $this->params['definition'])));
        }

        if ($this->params['routable'] ?? false) {
            $nodes->where('is_routable', 1);
        }

        if ($this->params['search'] ?? false) {
            // TODO: THIS IS SOOOOO WRONG
            $nodes->where('name', 'like', '%'.urldecode($this->params['search']).'%');
        }

        $whereIterator = 1;
        foreach ($this->where as $clause) {
            $alias = 'acc_'.$whereIterator;

            $nodes->join(DB::raw("ac_published_content as {$alias}"), function ($join) use ($alias, $clause) {
                $join->on($alias.'.node_id', '=', 'ac_published_nodes.id')
                    ->where(function ($sub) use ($alias) {
                        $sub->where($alias.'.locale', DB::raw('ac_published_locales.locale'))
                            ->orWhereNull($alias.'.locale');
                    })
                    ->where($alias.'.field', $clause['field'])
                    ->where($alias.'.content', $clause['operator'], $clause['value']);
            });

            $whereIterator++;
        }

        foreach ($this->whereIn as $clause) {
            $alias = 'acc_'.$whereIterator;

            $nodes->join(DB::raw("ac_published_content as {$alias}"), function ($join) use ($alias, $clause) {
                $join->on($alias.'.node_id', '=', 'ac_published_nodes.id')
                    ->where(function ($sub) use ($alias) {
                        $sub->where($alias.'.locale', DB::raw('ac_published_locales.locale'))
                            ->orWhereNull($alias.'.locale');
                    })
                    ->where($alias.'.field', $clause['field'])
                    ->whereIn($alias.'.content', $clause['values']);
            });

            $whereIterator++;
        }

        if (
            ($this->params['definition'] ?? false)
            && ($this->params['sortBy'] ?? false)
        ) {
            $supportedFields = (new ActiniteDefinitions)->supportedFields($this->params['definition']);

            if ($supportedFields->contains($this->params['sortBy'])) {

                $nodes->leftJoin('ac_published_content', function ($join) {
                    $join->on('ac_published_content.node_id', '=', 'ac_published_nodes.id')
                        ->where(function ($sub) {
                            $sub->where('ac_published_content.locale', DB::raw('ac_published_locales.locale'))
                                ->orWhereNull('ac_published_content.locale');
                        })
                        ->where('ac_published_content.field', $this->params['sortBy']);
                });

                $nodes->orderBy('ac_published_content.content', $this->params['sortDir'] ?? 'asc');

            }

        } elseif ($this->params['relatedTo'] ?? false) {
            $nodes->orderBy('r_order');
        }

        // log_query($nodes);

        return $nodes;
    }

    private function load()
    {
        $this->nodes = $this->hydrateContent($this->query()->get());
    }

    private function hydrateContent(Collection $nodes): Collection
    {
        $content = $this->contentQuery($nodes->pluck('id'));

        $hydrated = collect();

        $definedFields = [];

        foreach ($nodes as $node) {
            $relevant = $content->get($node->id)?->keyBy('field') ?: collect();

            if (config('actinite.bork')) {
                if (! array_key_exists($node->_definition, $definedFields)) {
                    $definedFields[$node->_definition] = (new ActiniteDefinitions)->get($node->_definition)->fields();
                }
            }

            foreach ($relevant as $field => $row) {
                $fieldContent = $row->content;
                if (config('actinite.bork')) {
                    $fieldDefinition = $definedFields[$node->_definition][$field] ?? null;
                    if ($fieldDefinition) {
                        $fieldContent = BorkService::bork($fieldDefinition, $fieldContent);
                    }
                }
                $node->{$field} = $fieldContent;
            }

            $hydrated->push($node);
        }

        return $hydrated;
    }

    public function paginate(int $perPage)
    {
        $nodes = $this->query()->paginate($perPage);

        $content = $this->contentQuery(collect($nodes->items())->pluck('id'));

        $nodes->through(function ($node) use ($content) {
            $relevant = $content->get($node->id)?->keyBy('field') ?: collect();

            foreach ($relevant as $field => $row) {
                $node->{$field} = $row->content;
            }

            return $node;
        });

        return $nodes;
    }

    private function contentQuery(Collection $ids)
    {
        return DB::table('ac_published_content')
            ->whereIn('node_id', $ids)
            ->where(function ($sub) {
                $sub->where('locale', $this->locale)
                    ->orWhereNull('locale');
            })
            ->get()
            ->groupBy('node_id');
    }

    private function loadIfNotLoaded()
    {
        if (! $this->loaded) {
            $this->load();
        }
    }
}
