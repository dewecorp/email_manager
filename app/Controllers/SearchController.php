<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

final class SearchController extends InboxController
{
    public function index(Request $request): Response
    {
        return $this->render($request, 'search');
    }
}
