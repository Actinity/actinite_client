<?php

namespace Actinity\ActiniteClient;

use ArrayAccess;
use JsonSerializable;

class Node implements JsonSerializable, ArrayAccess
{
    public function __construct(public array $data, private ActiniteClient $client) {}

    public function __get(string $name)
    {
        if(isset($this->data[$name])){
            return $this->data[$name];
        }
        if(isset($this->data['_relations'][$name])){
            return collect(array_map(fn($id) => $this->client->byId($id), $this->data['_relations'][$name]))
                ->filter(fn($item) => !!$item)
                ->values();
        }

        return null;
    }

    public function up(string $name)
    {
        return $this->client->reverseRelation($name,$this->id);
    }

    public function jsonSerialize(): array
    {
        return $this->data;
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists($offset, $this->data);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \Exception('Not implemented');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \Exception('Not implemented');
    }
}
