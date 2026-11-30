<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/** App texts editable from the CMS and served to the mobile apps. */
class Translation extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['text'];
}
