<?php
/**
 * Part of the Zap PHP Framework.
 */

use Zap\Core\Http\Route;
use Zap\Core\Http\Router;

return static function (Router $router): void {
    Route::get('/', 'HomeController@index')->name('home.index')->middleware('test');
};