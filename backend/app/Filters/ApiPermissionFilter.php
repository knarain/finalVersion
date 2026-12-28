<?php
namespace App\Filters;
use App\Libraries\{StaffAccess,StaffPolicy,Utils};
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\{RequestInterface,ResponseInterface};

class ApiPermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $rule = StaffPolicy::rule($request->getMethod(),$request->getPath());
        if ($rule === null) return null;
        if ($rule === false) return Utils::formatApiResponse(null,'API route not available.',404);
        return StaffAccess::deny(...$rule);
    }
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('Cache-Control','private, no-store, max-age=0');
    }
}
