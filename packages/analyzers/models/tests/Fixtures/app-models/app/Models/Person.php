<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An irregular plural: the convention must give `people`, not `persons`.
 */
class Person extends Model {}
