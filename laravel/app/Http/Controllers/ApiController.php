<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class ApiController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $this->syncDomainRequest($request);
        jisshi_run();
        return response('', http_response_code() ?: 200);
    }
}
