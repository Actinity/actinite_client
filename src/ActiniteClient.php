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

        $nodes = DB::table('ac_published_nodes')
            ->join('ac_published_locales','ac_published_locales.node_id','=','ac_published_nodes.id')
            ->where('ac_published_locales.locale',$this->locale)
            ->select('ac_published_nodes.id');

        if($params['parent'] ?? false) {
            $nodes->where('parent_id',$params['parent']);
        }

        if($params['routable'] ?? false) {
            $nodes->where('is_routable',1);
        }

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

    private function hydrateContent(Collection $nodes): Collection
    {
        $content = DB::table('ac_published_content')
            ->whereIn('node_id',$nodes->pluck('id'))
            ->whereIn('locale',$this->localeSearchOptions())
            ->orderBy('specificity', 'desc')
            ->get()
            ->groupBy('node_id');

        $hydrated = collect();

        foreach($nodes as $node) {
            $relevant = $content->get($node->id)->groupBy('field');

            foreach($relevant as $field => $options) {
                $node->{$field} = $options->first()->content;
            }

            $hydrated->push($node);
        }

        return $hydrated;
    }

    public function get($id): ?Node
    {
        $node = Node::join('ac_published_locales','ac_published_locales.node_id','=','ac_published_nodes.id')
            ->where('ac_published_locales.locale',$this->locale)
            ->where('ac_published_nodes.id',$id)
            ->select('ac_published_nodes.id')
            ->first();

        if(!$node) {
            return null;
        }

        return $this->hydrateContent(collect([$node]))->first();
    }


}
