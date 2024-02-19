<?php

namespace Actinity\ActiniteClient;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActiniteClient
{
    private string $locale = 'en_GB';
    private string $default = 'en';
    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function query(string $query): Collection
    {
        parse_str($query,$params);

        $nodes = Node::join('ac_published_locales','ac_published_locales.node_id','=','ac_published_nodes.id')
            ->where('ac_published_locales.locale',$this->locale)
            ->select('ac_published_nodes.*');


        if($params['relatedTo'] ?? false) {
            list($target,$relationName) = explode("|",$params['relatedTo']);
            $nodes->join('ac_published_relations','r_to','=','ac_published_nodes.id')
                ->where('r_from','=',$target)
                ->where('r_name',$relationName);
        }

        if($params['relatedFrom'] ?? false) {
            list($target,$relationName) = explode("|",$params['relatedFrom']);
            foreach (explode(",",$target) as $index => $tag) {
                $ri = 'r' . $index;
                $nodes->join(DB::raw("ac_published_relations as {$ri}"), "{$ri}.r_from", '=', 'ac_published_nodes.id')
                    ->where($ri . '.r_to', '=', $tag)
                    ->where($ri . '.r_name', $relationName);
            }
        }

        if($params['in'] ?? false) {
            $nodes->whereIn('ac_published_nodes.id',explode(',',$params['in']));
        }

        if($params['parent'] ?? false) {
            $nodes->where('parent_id',$params['parent']);
        }

        if($params['type'] ?? false) {
            $nodes->whereIn('type',explode('|',$params['type']));
        }

        if($params['routable'] ?? false) {
            $nodes->where('is_routable',1);
        }

        if($params['search'] ?? false) {
            // TODO: THIS IS SOOOOO WRONG
            $nodes->where('name','like','%'.urldecode($params['search']).'%');
        }

        $nodes->orderBy('ordering');

        return $this->hydrateContent($nodes->get());
    }

    private function localeSearchOptions(): array
    {
        return array_unique([
            $this->locale,
            substr($this->locale,0,2),
            substr($this->locale,-2,2),
            $this->default
        ]);
    }

    public function get($id): ?Node
    {
        $node = Node::join('ac_published_locales','ac_published_locales.node_id','=','ac_published_nodes.id')
            ->where('ac_published_locales.locale',$this->locale)
            ->select('ac_published_nodes.*');

        if(is_int($id)) {
            $node->where('ac_published_nodes.id',$id);
        } else {
            $node->where('ac_published_nodes.ref',$id);
        }

        $node = $node
            ->first();

        if(!$node) {
            return null;
        }

        return $this->hydrateContent(collect([$node]))->first();
    }

    private function hydrateContent(Collection $nodes): Collection
    {
        $content = DB::table('ac_published_content')
            ->whereIn('node_id',$nodes->pluck('id'))
            ->whereIn('locale',$this->localeSearchOptions())
            ->orderBy('specificity', 'desc');

        $content = $content
            ->get()
            ->groupBy('node_id');

        $hydrated = collect();

        foreach($nodes as $node) {
            $relevant = $content->get($node->id)?->groupBy('field') ?: [];

            foreach($relevant as $field => $options) {
                $node->{$field} = $options->first()->content;
            }

            $hydrated->push($node);
        }

        return $hydrated;
    }


}
