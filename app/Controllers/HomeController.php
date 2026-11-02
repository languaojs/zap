<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\App\Controllers;

use Zap\Core\Base\BaseController;

class HomeController extends BaseController
{
    public function index()
    {
        return $this->view('pages.home.index', [
            'title' => 'Welcome to Zap PHP Framework',
            '_description' => 'Welcome to Zap PHP Framework.',
        ]);
    }
}
