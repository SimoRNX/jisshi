<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
abstract class Controller
{
    protected function syncDomainRequest(Request $request): void
    {
        $_GET = $request->query();
        $_POST = $request->request->all();
        $_COOKIE = $request->cookies->all();
        foreach ($request->server->all() as $key => $value) $_SERVER[$key] = $value;
        $_SERVER['REQUEST_METHOD'] = $request->method();
        $_SERVER['REQUEST_URI'] = $request->getRequestUri();
        $_SERVER['QUERY_STRING'] = $request->getQueryString() ?? '';
        $_SERVER['HTTP_HOST'] = $request->getHost();
        if ($request->isSecure()) $_SERVER['HTTPS'] = 'on';
        foreach ($request->headers->all() as $name => $values) {
            $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
            $_SERVER[$key] = implode(', ', $values);
        }
        if ($request->bearerToken()) $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $request->bearerToken();
        if (empty($_FILES)) {
            $_FILES = [];
            foreach ($request->allFiles() as $name => $file) {
                if ($file instanceof UploadedFile) {
                    $_FILES[$name] = ['name'=>$file->getClientOriginalName(),'type'=>$file->getClientMimeType(),'tmp_name'=>$file->getPathname(),'error'=>$file->getError(),'size'=>$file->getSize()];
                }
            }
        }
        $path = trim($request->path(), '/');
        $apiRoutes = ['api/v1/modules'=>'api_v1_modules','api/v1/reports'=>'api_v1_reports','api/openapi'=>'api_openapi'];
        if (isset($apiRoutes[$path]) && empty($_GET['route'])) $_GET['route'] = $apiRoutes[$path];
    }
}
