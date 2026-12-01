<?php

declare(strict_types=1);

namespace AcMarche\Ad\Models;

use AcMarche\Ad\Database\Factories\CharterFactory;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The charter every author must accept before posting an ad.
 * There is a single charter: the latest record is the one in force.
 */
#[Connection('maria-ad')]
#[Fillable(['title', 'body'])]
#[Table(name: 'ad_charters')]
#[UseFactory(CharterFactory::class)]
final class Charter extends Model
{
    use HasFactory;

    public static function current(): ?self
    {
        return self::query()->latest('id')->first();
    }
}
