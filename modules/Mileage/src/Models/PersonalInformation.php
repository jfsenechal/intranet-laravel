<?php

declare(strict_types=1);

namespace AcMarche\Mileage\Models;

use AcMarche\Mileage\Database\Factories\PersonalInformationFactory;
use AcMarche\Mileage\Observers\PersonalInformationObserver;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Override;

#[UseFactory(PersonalInformationFactory::class)]
#[ObservedBy([PersonalInformationObserver::class])]
#[Connection('maria-mileage')]
#[Fillable([
    'car_license_plate1',
    'car_license_plate2',
    'postal_code',
    'street',
    'city',
    'college_trip_date',
    'username',
    'iban',
    'omnium',
])]
final class PersonalInformation extends Model
{
    use HasFactory;

    /**
     * Fields a declaration copies and cannot be created without.
     *
     * @var list<string>
     */
    public const array REQUIRED_FOR_DECLARATION = [
        'car_license_plate1',
        'street',
        'postal_code',
        'city',
        'iban',
    ];

    #[Override]
    public $timestamps = false;

    /**
     * An administrator creating a user stores a row with only omnium and college date,
     * so the row existing does not mean the beneficiary filled in their details.
     */
    public function isComplete(): bool
    {
        foreach (self::REQUIRED_FOR_DECLARATION as $attribute) {
            if (blank($this->{$attribute})) {
                return false;
            }
        }

        return true;
    }

    protected function casts(): array
    {
        return [
            'omnium' => 'boolean',
        ];
    }
}
