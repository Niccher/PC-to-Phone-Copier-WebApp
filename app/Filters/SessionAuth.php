<?php

namespace App\Filters;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Filters\FilterInterface;

/**
 * Enforces an active browser PHP session (sess_id). Returns HTTP 401 JSON for
 * API/AJAX requests and redirects unauthenticated browser navigations to /.
 */
class SessionAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = \Config\Services::session();

        if (!$session->get('sess_id')) {
            $path = ltrim($request->getUri()->getPath(), '/');
            $isApiOrAjax = str_starts_with($path, 'api/')
                || strtolower($request->getHeaderLine('X-Requested-With')) === 'xmlhttprequest'
                || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json');

            if ($isApiOrAjax) {
                return $this->respondUnauthorized();
            }

            return redirect()->to('/');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return;
    }

    private function respondUnauthorized()
    {
        return service('response')
            ->setStatusCode(401)
            ->setJSON([
                'status' => 0,
                'message' => 'Unauthorized. Session not found.'
            ]);
    }
}
