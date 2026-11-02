<?php 
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\App\Models;
use Zap\Core\Base\BaseModel;

class HomeModel extends BaseModel
{

    public function sayHello(string $name): string
    {
        return "Hello, $name!";
    }
    
}