<?php
return [
    'mode' => env('ACTINITE_MODE','database'),
    'host' => env('ACTINITE_HOST',null),
    'branch' => env('ACTINITE_BRANCH','production'),
    'bork' => env('ACTINITE_BORK',false),
];