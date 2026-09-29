<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * An item's texts in one locale (read model): the left text of a pair or
 * an order item, the right text of a pair, and a pair's review feedback.
 *
 * @property string $content_check_item_id
 * @property string $locale
 * @property string|null $text
 * @property string|null $match_text
 * @property string|null $feedback
 */
class ContentCheckItemTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'content_check_item_id';

    protected $keyType = 'string';
}
