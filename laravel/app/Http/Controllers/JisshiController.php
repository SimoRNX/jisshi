<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class JisshiController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Il kernel dominio preserva URL, sessioni, CSRF, header e workflow
        // esistenti. Laravel fornisce routing, container, Blade, Eloquent,
        // migrazioni, coda, scheduler e gestione errori.
        $this->syncDomainRequest($request);
        jisshi_run();
        return response('', http_response_code() ?: 200);
    }
}
