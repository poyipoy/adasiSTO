<?php

namespace App\Http\Middleware;

use App\Support\StoCategory;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetStoCategoryMiddleware
{
    public function handle(Request $request, Closure $next, string $category = StoCategory::RAW_MATERIAL): Response
    {
        $request->attributes->set('sto_category', StoCategory::normalize($category));

        return $next($request);
    }
}
