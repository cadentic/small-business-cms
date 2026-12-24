<?php

namespace App\Http\Middleware;

use App\Builder\Legacy;
use App\Builder\PageBuilder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After one of the old admin landing-page forms saves a page file,
 * bring that file into the page builder so both stay in step.
 */
class SyncLegacyPage
{
    public function __construct(private PageBuilder $builder)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $form = $request->segment(2);
        $template = Legacy::FORMS[$form] ?? null;
        $name = (string) $request->route('fileName');

        if ($template && $response->isSuccessful() && $request->input('Submit') === 'Submit' && $this->builder->exists($template, $name)) {
            $this->builder->importLegacy($template, $name);
        }

        return $response;
    }
}
