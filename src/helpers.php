<?php

use Actinity\ActiniteClient\ActiniteClient;

if (! function_exists('_r')) {
    function _r(string $content, array $replacements = []): string
    {
        if ($content) {
            foreach ($replacements as $key => $value) {
                $content = str_replace('{'.$key.'}', $value, $content);
            }
        }

        return $content;
    }
}

if (! function_exists('_t')) {
    function _t(string|int $ref, array $replacements = [], string $field = 'text'): string
    {
        $node = app(ActiniteClient::class)->get($ref);

        if ($node) {
            return _r($node->{$field}, $replacements);
        }

        return $ref;
    }
}
