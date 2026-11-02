<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\App\Models;

use Zap\Core\Base\BaseModel;

final class SmokeModel extends BaseModel
{
    protected function table(): string
    {
        return 'posts';
    }
}
