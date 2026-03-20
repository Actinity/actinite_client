<?php

namespace Actinity\ActiniteClient\Middleware;

use Actinity\ActiniteClient\ActiniteClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    private $actinite;

    public function __construct(ActiniteClient $actinite)
    {
        $this->actinite = $actinite;
    }

    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        if (! session('locale')) {
            session(['locale' => config('actinite.default.locale', 'en_GB')]);
        }

        $this->actinite->setLocale(session('locale'));

        return $next($request);
    }
}
