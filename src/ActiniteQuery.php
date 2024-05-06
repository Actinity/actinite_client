<?php

namespace Actinity\ActiniteClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActiniteQuery
{
    private $nodes;
    private $loaded = false;
    private $locale = 'en_US';
    private $params = [];

    private $where = [];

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

    public function contentWhere($field,$operator,$value = null): ActiniteQuery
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
        $nodes = Node::join('ac_published_locales','ac_published_locales.node_id','=','ac_published_nodes.id')
            ->where('ac_published_locales.locale',$this->locale)
            ->select('ac_published_nodes.*');


        if($this->params['relatedTo'] ?? false) {
            list($target,$relationName) = explode("|",$this->params['relatedTo']);
            $nodes->join('ac_published_relations','r_to','=','ac_published_nodes.id')
                ->where('r_from','=',$target)
                ->where('r_name',$relationName);
        }

        if($this->params['relatedFrom'] ?? false) {
            list($target,$relationName) = explode("|",$this->params['relatedFrom']);
            foreach (explode(",",$target) as $index => $tag) {
                $ri = 'r' . $index;
                $nodes->join(DB::raw("ac_published_relations as {$ri}"), "{$ri}.r_from", '=', 'ac_published_nodes.id')
                    ->where($ri . '.r_to', '=', $tag)
                    ->where($ri . '.r_name', $relationName);
            }
        }

        if($this->params['id'] ?? false) {
            $nodes->where('ac_published_nodes.id',$this->params['id']);
        }

        if($this->params['ref'] ?? false) {
            $nodes->where('ac_published_nodes.ref',$this->params['ref']);
        }

        if($this->params['in'] ?? false) {
            $nodes->whereIn('ac_published_nodes.id',explode(',',$this->params['in']));
        }

        if($this->params['parent'] ?? false) {
            $nodes->where('parent_id',$this->params['parent']);
        }

        if($this->params['type'] ?? false) {
            $nodes->whereIn('type',(new ActiniteTypes)->mergeDescendants(explode("|", $this->params['type'])));
        }

        if($this->params['routable'] ?? false) {
            $nodes->where('is_routable',1);
        }

        if($this->params['search'] ?? false) {
            // TODO: THIS IS SOOOOO WRONG
            $nodes->where('name','like','%'.urldecode($this->params['search']).'%');
        }

        $whereIterator = 1;
        foreach($this->where as $clause) {
            $alias = 'acc_'.$whereIterator;

            $nodes->join(DB::raw("ac_published_content as {$alias}"),function($join) use ($alias,$clause) {
                $join->on($alias.'.node_id','=','ac_published_nodes.id')
                    ->where(function($sub) use ($alias) {
                        $sub->where($alias.'.locale', DB::raw('ac_published_locales.locale'))
                            ->orWhereNull($alias.'.locale');
                    })
                    ->where($alias.'.field', $clause['field'])
                    ->where($alias.'.content', $clause['operator'], $clause['value']);
            });

            $whereIterator++;
        }


        if(
            ($this->params['type'] ?? false)
            && ($this->params['sortBy'] ?? false)
            && $this->params['sortBy'] !== 'ordering'
        ) {
            $supportedFields = (new ActiniteTypes())->supportedFields($this->params['type']);

            if($supportedFields->contains($this->params['sortBy'])) {

                $nodes->leftJoin('ac_published_content',function($join) {
                    $join->on('ac_published_content.node_id','=','ac_published_nodes.id')
                        ->where(function($sub) {
                            $sub->where('ac_published_content.locale', DB::raw('ac_published_locales.locale'))
                                ->orWhereNull('ac_published_content.locale');
                        })
                        ->where('ac_published_content.field', $this->params['sortBy']);
                });

                $nodes->orderBy('ac_published_content.content', $this->params['sortDir'] ?? 'asc');

            } else {
                $nodes->orderBy('ordering');
            }

        } else {
            $nodes->orderBy('ordering');
        }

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

        foreach($nodes as $node) {
            $relevant = $content->get($node->id)?->keyBy('field') ?: collect();

            foreach($relevant as $field => $row) {
                $node->{$field} = $row->content;
            }

            $hydrated->push($node);
        }

        return $hydrated;
    }

    public function paginate(int $perPage)
    {
        $nodes = $this->query()->paginate($perPage);

        $content = $this->contentQuery(collect($nodes->items())->pluck('id'));

        $nodes->through(function($node) use ($content) {
            $relevant = $content->get($node->id)?->keyBy('field') ?: collect();

            foreach($relevant as $field => $row) {
                $node->{$field} = $row->content;
            }

            return $node;
        });

        return $nodes;
    }

    private function contentQuery(Collection $ids)
    {
        return DB::table('ac_published_content')
            ->whereIn('node_id',$ids)
            ->where(function($sub) {
                $sub->where('locale',$this->locale)
                    ->orWhereNull('locale');
            })
            ->get()
            ->groupBy('node_id');
    }

    private function loadIfNotLoaded()
    {
        if(!$this->loaded) {
            $this->load();
        }
    }
}