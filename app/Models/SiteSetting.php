<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One editable piece of the website (see config/site_settings.php for which exist). */
class SiteSetting extends Model
{
    protected $fillable = ['key', 'value'];
}
