<?php

namespace Actinity\ActiniteClient;

use Illuminate\Support\Collection;

class Definition
{
    private $data;
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function fields(): Collection
    {
        return collect($this->data['fields']);
    }
}