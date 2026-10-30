<?php

namespace Actinity\ActiniteClient;

use ArrayAccess;
use Illuminate\Support\Collection;
use JsonSerializable;
use LogicException;

/** @implements ArrayAccess<string, mixed> */
class Node implements ArrayAccess, JsonSerializable
{
    private array $loadedRelations = [];

    public function __construct(
        private readonly ActiniteClient $client,
        public readonly string $id,
        public readonly string $_definition,
        public readonly ?string $_ref,
        private readonly array $fields,
        private readonly array $relationships,
        private readonly bool $apiMode = false,
        private readonly array $systemFields = [],
    ) {
        foreach (array_keys($fields) as $name) {
            Slug::field((string) $name);
        }
    }

    public function field(string $name): ?string
    {
        return $this->fields[Slug::field($name)] ?? null;
    }

    public function related(string $name): NodeQuery
    {
        $this->requireDatabaseMode();

        return NodeQuery::forRelation($this->client, $this->id, $name);
    }

    public function incoming(string $name): NodeQuery
    {
        $this->requireDatabaseMode();

        return NodeQuery::forRelation($this->client, $this->id, $name, incoming: true);
    }

    public function __get(string $name): mixed
    {
        if ($name === '_relations') {
            return $this->relationships === [] ? null : (object) $this->relationships;
        }

        if (array_key_exists($name, $this->systemFields)) {
            return $this->systemFields[$name];
        }

        if (array_key_exists($name, $this->fields)) {
            return $this->fields[$name];
        }

        if (array_key_exists($name, $this->loadedRelations)) {
            return $this->loadedRelations[$name];
        }

        if (array_key_exists($name, $this->relationships)) {
            return $this->loadedRelations[$name] = $this->apiMode
                ? collect($this->relationships[$name])->map(fn ($id) => $this->client->byId($id))->filter()->values()
                : $this->related($name)->get();
        }

        return null;
    }

    public function __isset(string $name): bool
    {
        if ($name === '_relations') {
            return $this->relationships !== [];
        }

        return array_key_exists($name, $this->systemFields)
            || array_key_exists($name, $this->fields)
            || array_key_exists($name, $this->loadedRelations)
            || array_key_exists($name, $this->relationships);
    }

    public function __set(string $name, mixed $value): void
    {
        throw new LogicException('Content nodes are read-only.');
    }

    public function __unset(string $name): void
    {
        throw new LogicException('Content nodes are read-only.');
    }

    /** @internal */
    public function setLoadedRelation(string $name, Collection $nodes): void
    {
        if (array_key_exists($name, $this->relationships)) {
            $this->loadedRelations[$name] = $nodes;
        }
    }

    public function jsonSerialize(): array
    {
        // Do not recursively serialize relationships: the graph can contain cycles.
        return [
            'id' => $this->id,
            '_definition' => $this->_definition,
            '_ref' => $this->_ref,
            '_relations' => $this->_relations,
        ] + $this->systemFields + $this->fields;
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->offsetGet($offset) !== null;
    }

    public function offsetGet(mixed $offset): mixed
    {
        return match ($offset) {
            'id' => $this->id,
            '_definition' => $this->_definition,
            '_ref' => $this->_ref,
            default => $this->__get($offset),
        };
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('Content nodes are read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('Content nodes are read-only.');
    }

    private function requireDatabaseMode(): void
    {
        if ($this->apiMode) {
            throw new LogicException('Fluent relationship queries require database mode.');
        }
    }
}
