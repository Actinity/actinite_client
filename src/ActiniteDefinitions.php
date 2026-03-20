<?php

namespace Actinity\ActiniteClient;

use Illuminate\Support\Collection;

class ActiniteDefinitions
{
    public function get(string $definition): ?Definition
    {
        $definition = config('actinite.definitions.'.$definition);

        if (! $definition) {
            return null;
        }

        $definition['fields'] = $this->resolveFields($definition);

        return new Definition($definition);
    }

    public function mergeDescendants(array $definitions): array
    {
        $all = [...$definitions];
        foreach ($definitions as $target) {
            foreach (config('actinite.definitions') as $potentialDefinition => $potentialDefinitionConfig) {
                if (in_array($target, ($potentialDefinitionConfig['inherits'] ?? []))) {
                    $all[] = $potentialDefinition;
                }
            }
        }

        return array_unique($all);
    }

    private function resolveFields(array $config): array
    {
        $fields = $config ? ($config['fields'] ?? []) : [];

        foreach ($config['inherits'] ?? [] as $inheritedDefinition) {
            $fields = array_merge(
                $fields,
                $this->resolveFields(config('actinite.definitions.'.$inheritedDefinition))
            );
        }

        return $fields;
    }

    public function supportedFields(string $definition): Collection
    {
        $fields = [];
        foreach (explode('|', $definition) as $oneDef) {
            $def = $this->get($oneDef);
            if ($def) {
                $fields = [...$fields, ...$def->fields()->keys()];
            }
        }

        return collect(array_unique($fields));
    }
}
