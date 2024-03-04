<?php

namespace Actinity\ActiniteClient;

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
}