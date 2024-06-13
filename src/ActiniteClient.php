<?php

namespace Actinity\ActiniteClient;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActiniteClient
{
    private string $locale = 'en_GB';

    public function __construct()
    {
        $this->locale = config('actinite.default.locale',$this->locale);
    }

    public function setLocale(string $locale): ActiniteClient
    {
        $this->locale = $locale;
        return $this;
    }

    public function query(string $query): ActiniteQuery
    {
        parse_str($query,$params);

        $query = new ActiniteQuery($this->locale);
        $query->setParams($params);

        return $query;
    }

    public function get($id): ?Node
    {
        return $this->query((is_int($id) ? "id=" : "ref=").$id)->first();
    }
}
