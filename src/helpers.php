<?php

use Illuminate\Support\Facades\Log;

if (! function_exists('log_json')) {
    function log_json(...$obj)
    {
        Log::info(json_encode($obj, JSON_PRETTY_PRINT));
    }
}

if (! function_exists('log_query')) {
    function log_query($query, $output = false)
    {
        if (is_a($query, \Illuminate\Database\Events\QueryExecuted::class)) {
            $sql = $query->sql;
            $bindings = $query->bindings;
        } else {
            $sql = $query->toSql();
            $bindings = $query->getBindings();
        }
        $query =
            vsprintf(str_replace('?', '%s', $sql), collect($bindings)->map(function ($binding) {
                return is_numeric($binding) ? $binding : "'{$binding}'";
            })->toArray());

        if ($output) {
            return $query;
        }

        Log::info($query);
    }
}


if(! function_exists('_r')) {
    function _r(string $content, array $replacements = []): string
    {
        if($content) {
            foreach ($replacements as $key => $value) {
                $content = str_replace("{" . $key . "}", $value, $content);
            }
        }
        return $content;
    }
}

if(! function_exists('_t')) {
    function _t(string|int $ref, array $replacements = [], string $field = 'text'): string
    {
        $node = app(\Actinity\ActiniteClient\ActiniteClient::class)->get($ref);

        if($node) {
            return _r($node->{$field},$replacements);
        }

        return $ref;
    }
}

function getValidTagIdsForDefinition($definition): \Illuminate\Support\Collection
{
    // TODO: This is pretty ungainly. Should have a class helper or something.

    return \Illuminate\Support\Facades\DB::table('ac_published_relations')
        ->join('ac_published_nodes','r_from','=','ac_published_nodes.id')
        ->join('ac_published_locales','ac_published_locales.node_id','=','ac_published_nodes.id')
        ->selectRaw('distinct r_to')
        ->where('r_name','tag')
        ->where('locale',session('locale'))
        ->whereIn('ac_published_nodes._definition',explode('|',$definition))
        ->get()
        ->pluck('r_to');
}