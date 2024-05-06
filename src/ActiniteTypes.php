<?php

namespace Actinity\ActiniteClient;

use Illuminate\Support\Collection;

class ActiniteTypes
{
    public function get(string $type): ?Type
    {
        $type = config('actinite.types.'.$type);

        if(!$type) {
            return null;
        }

        $type['fields'] = $this->resolveFields($type);

        return new Type($type);
    }

    public function mergeDescendants(array $types): array
    {
        $all = [...$types];
        foreach($types as $target) {
            foreach(config('actinite.types') as $potentialType => $potentialTypeConfig) {
                if(in_array($target,($potentialTypeConfig['inherits'] ?? []))) {
                    $all[] = $potentialType;
                }
            }
        }
        return array_unique($all);
    }

    private function resolveFields(array $config): array
    {
        $fields = $config ? ($config['fields'] ?? []) : [];

        foreach($config['inherits'] ?? [] as $inheritedType) {
            $fields = array_merge(
                $fields,
                $this->resolveFields(config('actinite.types.'.$inheritedType))
            );
        }

        return $fields;
    }

    public function supportedFields(string $typeString): Collection
    {
        $fields = [];
        foreach(explode("|",$typeString) as $oneType) {
            $type = $this->get($oneType);
            if($type) {
                $fields = [...$fields,...$type->fields()->keys()];
            }
        }

        return collect(array_unique($fields));
    }
}