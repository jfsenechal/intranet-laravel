<?php

declare(strict_types=1);

use AcMarche\Hrm\Enums\RolesEnum;
use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Enums\TrainingTypeEnum;
use AcMarche\Hrm\Filament\Exports\EmployeeExport;
use AcMarche\Hrm\Filament\Resources\Contracts\Pages\ViewContract;
use AcMarche\Hrm\Filament\Resources\Employees\EmployeeResource;
use AcMarche\Hrm\Filament\Resources\Employees\Pages\CreateEmployee;
use AcMarche\Hrm\Filament\Resources\Employees\Pages\EditEmployee;
use AcMarche\Hrm\Filament\Resources\Employees\Pages\ListEmployees;
use AcMarche\Hrm\Filament\Resources\Employees\Pages\ViewEmployee;
use AcMarche\Hrm\Filament\Resources\Employees\RelationManagers\AbsencesRelationManager;
use AcMarche\Hrm\Filament\Resources\Employees\RelationManagers\ContractsRelationManager;
use AcMarche\Hrm\Filament\Resources\Employees\RelationManagers\TrainingsRelationManager;
use AcMarche\Hrm\Filament\Resources\Trainings\Pages\ViewTraining;
use AcMarche\Hrm\Models\Application;
use AcMarche\Hrm\Models\Contract;
use AcMarche\Hrm\Models\ContractNature;
use AcMarche\Hrm\Models\Deadline;
use AcMarche\Hrm\Models\Direction;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Hrm\Models\JobFunction;
use AcMarche\Hrm\Models\Prerequisite;
use AcMarche\Hrm\Models\Service;
use AcMarche\Hrm\Models\SmsReminder;
use AcMarche\Hrm\Models\Training;
use AcMarche\Security\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\LaravelPdf\Facades\Pdf;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('hrm-panel'));
    $hrmAdminRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_ADMIN->value]);
    $this->adminUser = User::factory()->create(['is_administrator' => true]);
    $this->adminUser->roles()->attach($hrmAdminRole);
    $this->actingAs($this->adminUser);
});

describe('page rendering', function (): void {
    it('can render the index page', function (): void {
        Livewire::test(ListEmployees::class)
            ->assertOk();
    });

    it('can render the create page', function (): void {
        Livewire::test(CreateEmployee::class)
            ->assertOk();
    });

    it('can render the view page', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, [
            'record' => $record->id,
        ])
            ->assertOk();
    });

    it('can render the edit page', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(EditEmployee::class, [
            'record' => $record->id,
        ])
            ->assertOk()
            ->assertSchemaStateSet([
                'last_name' => $record->last_name,
                'first_name' => $record->first_name,
            ]);
    });
});

describe('trainings tab', function (): void {
    it('groups the trainings by type with the type description and a total duration', function (): void {
        $employee = Employee::factory()->create();

        $training = Training::factory()->for($employee)->create([
            'name' => 'Gestion du temps',
            'training_type' => TrainingTypeEnum::TYPE1->value,
            'duration_minutes' => 90,
            'start_date' => '2026-03-02',
            'end_date' => '2026-03-04',
            'certificate_received' => true,
        ]);
        Training::factory()->for($employee)->create([
            'name' => 'Secourisme',
            'training_type' => TrainingTypeEnum::TYPE1->value,
            'duration_minutes' => 30,
            'start_date' => '2026-04-10',
            'end_date' => '2026-04-10',
            'certificate_received' => true,
        ]);
        Training::factory()->for($employee)->create([
            'name' => 'Excel avance',
            'training_type' => TrainingTypeEnum::TYPE3->value,
            'duration_minutes' => 60,
            'start_date' => '2026-05-05',
            'end_date' => null,
            'certificate_received' => true,
        ]);

        Livewire::test(ViewEmployee::class, ['record' => $employee->id])
            ->assertOk()
            ->assertSee('Formation '.TrainingTypeEnum::TYPE1->getLabel())
            ->assertSee('Formation '.TrainingTypeEnum::TYPE3->getLabel())
            ->assertDontSee('Formation '.TrainingTypeEnum::TYPE2->getLabel())
            ->assertSee(TrainingTypeEnum::TYPE1->getDescription())
            ->assertSee('Gestion du temps')
            ->assertSee('02/03/2026')
            ->assertSee('04/03/2026')
            ->assertSee('Excel avance')
            ->assertSee('2h')
            ->assertSee('1h')
            ->assertSee(ViewTraining::getUrl(['record' => $training], panel: 'hrm-panel'));
    });

    it('keeps the hours of a training without certificate out of the total', function (): void {
        $employee = Employee::factory()->create();

        Training::factory()->for($employee)->create([
            'name' => 'Gestion du temps',
            'training_type' => TrainingTypeEnum::TYPE1->value,
            'duration_minutes' => 120,
            'certificate_received' => true,
        ]);
        Training::factory()->for($employee)->create([
            'name' => 'Aromatherapie',
            'training_type' => TrainingTypeEnum::TYPE1->value,
            'duration_minutes' => 180,
            'certificate_received' => false,
        ]);

        Livewire::test(ViewEmployee::class, ['record' => $employee->id])
            ->assertOk()
            ->assertSee('Aromatherapie')
            ->assertSee('2 formation(s) · 2h')
            ->assertSee('3h non comptabilisée(s)')
            ->assertSee('Hors quota (attestation non reçue)');
    });

    it('shows a placeholder when the employee has no training', function (): void {
        $employee = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $employee->id])
            ->assertOk()
            ->assertSee('Aucune formation encodée pour cet agent.');
    });
});

describe('crud operations', function (): void {
    it('can create an employee', function (): void {
        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'last_name' => 'Doe',
                'first_name' => 'John',
            ])
            ->call('create')
            ->assertNotified()
            ->assertHasNoFormErrors();

        assertDatabaseHas(Employee::class, [
            'last_name' => 'Doe',
            'first_name' => 'John',
        ]);
    });

    it('can update an employee', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(EditEmployee::class, [
            'record' => $record->id,
        ])
            ->fillForm([
                'last_name' => 'NewLastName',
            ])
            ->call('save')
            ->assertNotified()
            ->assertHasNoFormErrors();

        assertDatabaseHas(Employee::class, [
            'id' => $record->id,
            'last_name' => 'NewLastName',
        ]);
    });

    it('can save the emergency contact', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(EditEmployee::class, [
            'record' => $record->id,
        ])
            ->fillForm([
                'emergency_contact' => 'Jane Doe - 0470 12 34 56',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        assertDatabaseHas(Employee::class, [
            'id' => $record->id,
            'emergency_contact' => 'Jane Doe - 0470 12 34 56',
        ]);
    });

    it('can save the function of a candidate', function (): void {
        $record = Employee::factory()->create(['status' => StatusEnum::APPLICATION]);

        Livewire::test(EditEmployee::class, [
            'record' => $record->id,
        ])
            ->fillForm([
                'job_title' => 'Aide-soignante',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        assertDatabaseHas(Employee::class, [
            'id' => $record->id,
            'job_title' => 'Aide-soignante',
        ]);
    });
});

describe('form validation', function (): void {
    it('validates the form data on create', function (array $data, array $errors): void {
        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'last_name' => 'Doe',
                'first_name' => 'John',
                ...$data,
            ])
            ->call('create')
            ->assertHasFormErrors($errors)
            ->assertNotNotified();
    })->with([
        '`last_name` is required' => [['last_name' => null], ['last_name' => 'required']],
        '`first_name` is required' => [['first_name' => null], ['first_name' => 'required']],
        '`last_name` is max 100 characters' => [['last_name' => Str::random(101)], ['last_name' => 'max']],
        '`first_name` is max 100 characters' => [['first_name' => Str::random(101)], ['first_name' => 'max']],
    ]);
});

describe('model behavior', function (): void {
    it('automatically generates a uuid on creation', function (): void {
        $employee = Employee::factory()->create(['uuid' => null]);

        expect($employee->uuid)
            ->not->toBeNull()
            ->toBeString();
    });

    it('casts status to StatusEnum', function (): void {
        $employee = Employee::factory()->create(['status' => StatusEnum::AGENT->value]);

        expect($employee->status)->toBe(StatusEnum::AGENT);
    });

    it('casts is_archived as boolean', function (): void {
        $employee = Employee::factory()->create(['is_archived' => true]);

        expect($employee->is_archived)->toBeTrue();
    });
});

describe('table', function (): void {
    it('shows employees in the listing', function (): void {
        $records = Employee::factory(3)->create();

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->assertCanSeeTableRecords($records);
    });

    it('filters employees by a part of their city', function (): void {
        $inMarche = Employee::factory()->create(['city' => 'Marche-en-Famenne']);
        $inHotton = Employee::factory()->create(['city' => 'Hotton']);
        $withoutCity = Employee::factory()->create(['city' => null]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('city', ['city' => ' marche '])
            ->assertCanSeeTableRecords([$inMarche])
            ->assertCanNotSeeTableRecords([$inHotton, $withoutCity]);
    });

    it('filters employees by the start of their postal code', function (): void {
        $inMarche = Employee::factory()->create(['postal_code' => 6900, 'city' => 'Marche-en-Famenne']);
        $inHotton = Employee::factory()->create(['postal_code' => 6990, 'city' => 'Hotton']);
        $inNamur = Employee::factory()->create(['postal_code' => 5000, 'city' => 'Namur']);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('city', ['city' => '69'])
            ->assertCanSeeTableRecords([$inMarche, $inHotton])
            ->assertCanNotSeeTableRecords([$inNamur]);
    });

    it('shows the postal code and the city in the listing', function (): void {
        Employee::factory()->create(['postal_code' => 6900, 'city' => 'Marche-en-Famenne']);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->assertTableColumnExists('postal_code')
            ->assertTableColumnExists('city')
            ->assertSee('6900')
            ->assertSee('Marche-en-Famenne');
    });

    it('filters employees by employer through their contracts', function (): void {
        $employer = AcMarche\Hrm\Models\Employer::factory()->create(['parent_id' => null]);
        $otherEmployer = AcMarche\Hrm\Models\Employer::factory()->create(['parent_id' => null]);

        $matching = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $matching->id,
            'employer_id' => $employer->id,
        ]);

        $nonMatching = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $nonMatching->id,
            'employer_id' => $otherEmployer->id,
        ]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('employer_id', $employer->id)
            ->assertCanSeeTableRecords([$matching])
            ->assertCanNotSeeTableRecords([$nonMatching]);
    });

    it('filters employees by a parent employer alone or together with its children', function (): void {
        $ville = AcMarche\Hrm\Models\Employer::factory()->create(['parent_id' => null]);
        $villeChild = AcMarche\Hrm\Models\Employer::factory()->create(['parent_id' => $ville->id]);

        $atVille = Employee::factory()->create();
        Contract::factory()->create(['employee_id' => $atVille->id, 'employer_id' => $ville->id]);

        $atChild = Employee::factory()->create();
        Contract::factory()->create(['employee_id' => $atChild->id, 'employer_id' => $villeChild->id]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('employer_id', $ville->id)
            ->assertCanSeeTableRecords([$atVille])
            ->assertCanNotSeeTableRecords([$atChild])
            ->filterTable('employer_id', $ville->id.'-children')
            ->assertCanSeeTableRecords([$atVille, $atChild]);
    });

    it('ignores contracts that are no longer running when filtering by employer', function (): void {
        $employer = AcMarche\Hrm\Models\Employer::factory()->create(['parent_id' => null]);
        $otherEmployer = AcMarche\Hrm\Models\Employer::factory()->create(['parent_id' => null]);

        $movedAway = Employee::factory()->create(['last_name' => 'Parti']);
        Contract::factory()->for($movedAway)->create([
            'employer_id' => $employer->id,
            'is_closed' => true,
            'start_date' => now()->subYears(2),
            'end_date' => now()->subYear(),
        ]);
        Contract::factory()->for($movedAway)->create([
            'employer_id' => $otherEmployer->id,
            'is_closed' => false,
            'start_date' => now()->subMonth(),
            'end_date' => null,
        ]);

        $stillThere = Employee::factory()->create(['last_name' => 'Reste']);
        Contract::factory()->for($stillThere)->create([
            'employer_id' => $employer->id,
            'is_closed' => false,
            'start_date' => now()->subMonth(),
            'end_date' => null,
        ]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('employer_id', $employer->id)
            ->assertCanSeeTableRecords([$stillThere])
            ->assertCanNotSeeTableRecords([$movedAway]);
    });

    it('shows the requested functions of a candidate in the functions column', function (): void {
        $candidate = Employee::factory()->create(['status' => StatusEnum::APPLICATION]);
        $nurse = JobFunction::factory()->create(['name' => 'Aide-soignant']);
        $childcare = JobFunction::factory()->create(['name' => 'Puériculteur']);
        Application::factory()->for($candidate)->create(['job_function_id' => $nurse->id]);
        Application::factory()->for($candidate)->create(['job_function_id' => $nurse->id]);
        Application::factory()->for($candidate)->create(['job_function_id' => $childcare->id]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('status', StatusEnum::APPLICATION->value)
            ->assertTableColumnStateSet('active_functions', 'Aide-soignant, Puériculteur', $candidate);
    });

    it('shows the active contract functions of an agent, not the requested ones', function (): void {
        $agent = Employee::factory()->create(['status' => StatusEnum::AGENT]);
        Contract::factory()->for($agent)->create([
            'job_title' => 'Educatrice',
            'is_closed' => false,
            'start_date' => now()->subMonth(),
            'end_date' => null,
        ]);
        Application::factory()->for($agent)->create([
            'job_function_id' => JobFunction::factory()->create(['name' => 'Cuisinier'])->id,
        ]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('status', StatusEnum::AGENT->value)
            ->assertTableColumnStateSet('active_functions', 'Educatrice', $agent);
    });
});

describe('table scoping by role', function (): void {
    it('shows a direction head only the employees of their direction', function (): void {
        $directionRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_DIRECTION->value]);
        $director = User::factory()->create(['is_administrator' => false, 'username' => 'director1']);
        $director->roles()->attach($directionRole);

        $direction = Direction::factory()->create(['director' => 'director1']);
        $otherDirection = Direction::factory()->create(['director' => 'someone-else']);

        $visible = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $visible->id,
            'direction_id' => $direction->id,
            'is_closed' => false,
            'is_suspended' => false,
            'end_date' => null,
        ]);

        $hidden = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $hidden->id,
            'direction_id' => $otherDirection->id,
            'is_closed' => false,
            'is_suspended' => false,
            'end_date' => null,
        ]);

        $this->actingAs($director);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$visible])
            ->assertCanNotSeeTableRecords([$hidden]);
    });

    it('shows no employees to a direction head without a direction', function (): void {
        $directionRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_DIRECTION->value]);
        $director = User::factory()->create(['is_administrator' => false, 'username' => 'orphan']);
        $director->roles()->attach($directionRole);

        $employee = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $employee->id,
            'is_closed' => false,
            'is_suspended' => false,
            'end_date' => null,
        ]);

        $this->actingAs($director);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->assertCanNotSeeTableRecords([$employee]);
    });

    it('shows a ville reader only employees under the ville employer tree', function (): void {
        $readRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_VILLE_READ->value]);
        $reader = User::factory()->create(['is_administrator' => false, 'username' => 'villereader']);
        $reader->roles()->attach($readRole);

        $ville = AcMarche\Hrm\Models\Employer::factory()->create(['slug' => 'ville', 'parent_id' => null]);
        $villeChild = AcMarche\Hrm\Models\Employer::factory()->create(['parent_id' => $ville->id]);
        $cpas = AcMarche\Hrm\Models\Employer::factory()->create(['slug' => 'cpas', 'parent_id' => null]);

        $visible = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $visible->id,
            'employer_id' => $villeChild->id,
        ]);

        $hidden = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $hidden->id,
            'employer_id' => $cpas->id,
        ]);

        $this->actingAs($reader);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$visible])
            ->assertCanNotSeeTableRecords([$hidden]);
    });

    it('shows a ville reader employees whose ville contracts are all inactive', function (): void {
        $readRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_VILLE_READ->value]);
        $reader = User::factory()->create(['is_administrator' => false, 'username' => 'villereader']);
        $reader->roles()->attach($readRole);

        $ville = AcMarche\Hrm\Models\Employer::factory()->create(['slug' => 'ville', 'parent_id' => null]);

        $employee = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $employee->id,
            'employer_id' => $ville->id,
            'is_closed' => true,
            'end_date' => now()->subYear(),
        ]);

        $this->actingAs($reader);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$employee]);
    });

    /**
     * The HR database holds pseudo records used as note holders (`@ Traitements
     * du mois Ville`, `@ RECRUTEMENT`, ...). They carry no contract at all, so
     * the department condition keeps them out of a reader's listing.
     */
    it('hides employees without any contract from a ville reader', function (): void {
        $readRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_VILLE_READ->value]);
        $reader = User::factory()->create(['is_administrator' => false, 'username' => 'villereader']);
        $reader->roles()->attach($readRole);

        AcMarche\Hrm\Models\Employer::factory()->create(['slug' => 'ville', 'parent_id' => null]);

        $pseudoRecord = Employee::factory()->create([
            'last_name' => '@ Traitements du mois Ville',
            'username' => null,
        ]);

        $this->actingAs($reader);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->assertCanNotSeeTableRecords([$pseudoRecord]);
    });
});

describe('relation manager visibility', function (): void {
    it('shows the relation manager tabs to a direction head for an employee in their direction', function (): void {
        $directionRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_DIRECTION->value]);
        $director = User::factory()->create(['is_administrator' => false, 'username' => 'director1']);
        $director->roles()->attach($directionRole);

        $direction = Direction::factory()->create(['director' => 'director1']);

        $employee = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $employee->id,
            'direction_id' => $direction->id,
            'is_closed' => false,
            'is_suspended' => false,
            'end_date' => null,
        ]);

        $this->actingAs($director);

        expect(ContractsRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeTrue()
            ->and(AbsencesRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeTrue()
            ->and(TrainingsRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeTrue();
    });

    it('hides the relation manager tabs from a direction head for an employee outside their direction', function (): void {
        $directionRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_DIRECTION->value]);
        $director = User::factory()->create(['is_administrator' => false, 'username' => 'director1']);
        $director->roles()->attach($directionRole);

        Direction::factory()->create(['director' => 'director1']);
        $otherDirection = Direction::factory()->create(['director' => 'someone-else']);

        $employee = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $employee->id,
            'direction_id' => $otherDirection->id,
            'is_closed' => false,
            'is_suspended' => false,
            'end_date' => null,
        ]);

        $this->actingAs($director);

        expect(ContractsRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeFalse()
            ->and(AbsencesRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeFalse()
            ->and(TrainingsRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeFalse();
    });

    it('shows the relation manager tabs to an hrm administrator', function (): void {
        $employee = Employee::factory()->create();

        expect(ContractsRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeTrue()
            ->and(AbsencesRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeTrue()
            ->and(TrainingsRelationManager::canViewForRecord($employee, ViewEmployee::class))->toBeTrue();
    });

    it('lets a direction head reach the record pages of their own agents', function (): void {
        $directionRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_DIRECTION->value]);
        $director = User::factory()->create(['is_administrator' => false, 'username' => 'director1']);
        $director->roles()->attach($directionRole);
        $direction = Direction::factory()->create(['director' => 'director1']);
        $contract = Contract::factory()->create(['direction_id' => $direction->id]);

        // Filament gates each view page on `viewAny` before checking the record,
        // so the director needs both to open one of their agents' records.
        expect($director->can('viewAny', Contract::class))->toBeTrue()
            ->and($director->can('view', $contract))->toBeTrue()
            ->and($director->can('viewAny', AcMarche\Hrm\Models\Absence::class))->toBeTrue()
            ->and($director->can('viewAny', Training::class))->toBeTrue();
    });

    it('keeps valorizations restricted to administrators, having no standalone resource', function (): void {
        $directionRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_DIRECTION->value]);
        $director = User::factory()->create(['is_administrator' => false, 'username' => 'director1']);
        $director->roles()->attach($directionRole);

        expect($director->can('viewAny', AcMarche\Hrm\Models\Valorization::class))->toBeFalse();
    });
});

describe('emploi tab', function (): void {
    it('displays the prerequisite details inline on the view page', function (): void {
        $prerequisite = Prerequisite::factory()->create([
            'name' => 'Prérequis A1',
            'profession' => 'Ingénieur civil',
        ]);
        $record = Employee::factory()->create(['prerequisite_id' => $prerequisite->id]);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertSee('Prérequis A1')
            ->assertSee('Ingénieur civil');
    });

    it('links each active contract to its view page', function (): void {
        $record = Employee::factory()->create();
        $contract = Contract::factory()->create([
            'employee_id' => $record->id,
            'job_title' => 'Agent administratif',
            'is_suspended' => false,
        ]);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertSee('Agent administratif')
            ->assertSee(ViewContract::getUrl(['record' => $contract]), escape: false);
    });

    it('shows the nature of each active contract', function (): void {
        $nature = ContractNature::factory()->create(['name' => 'Statutaire']);
        $record = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $record->id,
            'contract_nature_id' => $nature->id,
            'is_suspended' => false,
        ]);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertSee('Statutaire');
    });

    it('reads the relations of the active contracts in a single query each', function (): void {
        $record = Employee::factory()->create();
        foreach (range(1, 3) as $ignored) {
            Contract::factory()->create([
                'employee_id' => $record->id,
                'contract_nature_id' => ContractNature::factory()->create()->id,
                'is_suspended' => false,
            ]);
        }

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk();

        $natureQueries = array_filter(
            $queries,
            fn (string $sql): bool => str_contains($sql, 'contract_natures'),
        );

        // Relation autoloading batches the whole set: one query, not one per contract.
        expect($natureQueries)->toHaveCount(1);
    });

    it('links the replaced employee of an active contract to their view page', function (): void {
        $replaced = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Marie']);
        $record = Employee::factory()->create();
        Contract::factory()->create([
            'employee_id' => $record->id,
            'replaces_id' => $replaced->id,
            'is_suspended' => false,
        ]);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertSee('Remplace')
            ->assertSee('Dupont Marie')
            ->assertSee(ViewEmployee::getUrl(['record' => $replaced]), escape: false);
    });

    it('links the agent replacing the employee to their view page', function (): void {
        $record = Employee::factory()->create();
        $replacement = Employee::factory()->create(['last_name' => 'Durand', 'first_name' => 'Paul']);
        Contract::factory()->create([
            'employee_id' => $replacement->id,
            'replaces_id' => $record->id,
            'is_closed' => false,
            'is_suspended' => false,
        ]);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertSee('Remplacé par')
            ->assertSee('Durand Paul')
            ->assertSee(ViewEmployee::getUrl(['record' => $replacement]), escape: false);
    });

    it('does not list a replacement whose contract is closed', function (): void {
        $record = Employee::factory()->create();
        $replacement = Employee::factory()->create(['last_name' => 'Durand', 'first_name' => 'Paul']);
        Contract::factory()->create([
            'employee_id' => $replacement->id,
            'replaces_id' => $record->id,
            'is_closed' => true,
        ]);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertDontSee('Remplacé par')
            ->assertDontSee('Durand Paul');
    });

    it('does not link an active contract the user may not view', function (): void {
        $readRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_VILLE_READ->value]);
        $user = User::factory()->create(['is_administrator' => false, 'username' => 'jdoe']);
        $user->roles()->attach($readRole);

        $ville = AcMarche\Hrm\Models\Employer::factory()->create(['slug' => 'ville', 'parent_id' => null]);
        $cpas = AcMarche\Hrm\Models\Employer::factory()->create(['slug' => 'cpas', 'parent_id' => null]);

        $record = Employee::factory()->create(['username' => 'jdoe']);
        Contract::factory()->create([
            'employee_id' => $record->id,
            'employer_id' => $ville->id,
            'is_suspended' => false,
        ]);
        $cpasContract = Contract::factory()->create([
            'employee_id' => $record->id,
            'employer_id' => $cpas->id,
            'job_title' => 'Aide familiale',
            'is_suspended' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertSee('Aide familiale')
            ->assertDontSee(ViewContract::getUrl(['record' => $cpasContract]), escape: false);
    });
});

describe('export pdf action', function (): void {
    it('renders the export pdf action on the view page', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertActionExists('exportPdf');
    });

    it('can trigger the export pdf action without relations', function (): void {
        Pdf::fake();
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->callAction('exportPdf', data: ['relations' => []])
            ->assertHasNoActionErrors();

        Pdf::assertRespondedWithPdf(fn (Spatie\LaravelPdf\PdfBuilder $pdf): bool => $pdf->viewName === 'hrm::pdf.employee'
            && array_key_exists('employee', $pdf->viewData)
            && ($pdf->viewData['selectedRelations'] ?? null) === []);
    });

    it('can trigger the export pdf action with selected relations', function (): void {
        Pdf::fake();
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->callAction('exportPdf', data: ['relations' => ['contracts', 'absences']])
            ->assertHasNoActionErrors();

        Pdf::assertRespondedWithPdf(fn (Spatie\LaravelPdf\PdfBuilder $pdf): bool => $pdf->viewName === 'hrm::pdf.employee'
            && ($pdf->viewData['selectedRelations'] ?? null) === ['contracts', 'absences']);
    });
});

describe('header actions authorization', function (): void {
    it('shows the header actions to an hrm administrator', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertActionExists('edit')
            ->assertActionExists('delete');
    });

    it('hides the header actions from a non-administrator hrm user', function (): void {
        $readRole = Role::factory()->create(['name' => RolesEnum::ROLE_GRH_VILLE_READ->value]);
        $user = User::factory()->create(['is_administrator' => false, 'username' => 'jdoe']);
        $user->roles()->attach($readRole);
        $record = Employee::factory()->create(['username' => 'jdoe']);
        $this->actingAs($user);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->assertOk()
            ->assertActionDoesNotExist('edit')
            ->assertActionDoesNotExist('delete');
    });
});

describe('delete action', function (): void {
    it('deletes the employee together with its related records', function (): void {
        $record = Employee::factory()->create();
        $contract = Contract::factory()->create(['employee_id' => $record->id]);
        $deadline = Deadline::factory()->create(['employee_id' => $record->id]);
        $application = Application::factory()->create(['employee_id' => $record->id]);
        $smsReminder = SmsReminder::factory()->create(['employee_id' => $record->id]);

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->callAction('delete')
            ->assertHasNoActionErrors();

        expect(Employee::query()->find($record->id))->toBeNull()
            ->and(Contract::query()->find($contract->id))->toBeNull()
            ->and(Deadline::query()->find($deadline->id))->toBeNull()
            ->and(Application::query()->find($application->id))->toBeNull()
            ->and($smsReminder->fresh()->employee_id)->toBeNull();
    });
});

describe('create actions with relationship selects', function (): void {
    it('can mount the add evaluation action modal', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->mountAction('addEvaluation')
            ->assertActionMounted('addEvaluation')
            ->assertHasNoActionErrors();
    });

    it('can create an evaluation for the employee', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->callAction('addEvaluation', [
                'result' => AcMarche\Hrm\Enums\EvaluationResultEnum::cases()[0]->value,
                'evaluation_date' => now()->toDateString(),
            ])
            ->assertHasNoActionErrors();

        assertDatabaseHas(AcMarche\Hrm\Models\Evaluation::class, [
            'employee_id' => $record->id,
        ]);
    });

    it('can mount the add internship action modal', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->mountAction('addInternship')
            ->assertActionMounted('addInternship')
            ->assertHasNoActionErrors();
    });

    it('can mount the add application action modal', function (): void {
        $record = Employee::factory()->create();

        Livewire::test(ViewEmployee::class, ['record' => $record->id])
            ->mountAction('addApplication')
            ->assertActionMounted('addApplication')
            ->assertHasNoActionErrors();
    });
});

describe('export xlsx action', function (): void {
    it('renders the export action on the index page', function (): void {
        Livewire::test(ListEmployees::class)
            ->assertActionExists('export');
    });

    it('can trigger the export action with all columns', function (): void {
        Employee::factory(2)->create();

        Livewire::test(ListEmployees::class)
            ->callAction('export', data: ['columns' => array_keys(EmployeeExport::columns())])
            ->assertHasNoActionErrors();
    });

    it('can trigger the export action with a subset of columns', function (): void {
        Employee::factory(2)->create();

        Livewire::test(ListEmployees::class)
            ->callAction('export', data: ['columns' => ['last_name', 'first_name', 'private_email']])
            ->assertHasNoActionErrors();
    });

    it('includes the birth date column', function (): void {
        $record = Employee::factory()->create(['birth_date' => '1980-05-12']);

        $export = new EmployeeExport(Employee::query(), ['birth_date']);

        expect($export->headings())->toBe(['Date de naissance'])
            ->and($export->map($record))->toBe(['12/05/1980']);
    });

    it('reads the function from the active contracts and ignores the closed ones', function (): void {
        $record = Employee::factory()->create();
        Contract::factory()->for($record)->create([
            'job_title' => 'Educatrice specialisee',
            'is_closed' => false,
            'start_date' => now()->subMonth(),
            'end_date' => null,
        ]);
        Contract::factory()->for($record)->create([
            'job_title' => 'Ancienne fonction',
            'is_closed' => true,
            'start_date' => now()->subYears(2),
            'end_date' => now()->subYear(),
        ]);

        $export = new EmployeeExport(Employee::query(), ['active_functions']);

        expect($export->headings())->toBe(['Fonction'])
            ->and($export->map($record->fresh()))->toBe(['Educatrice specialisee']);
    });

    it('exports the function of an employee holding a single active contract', function (): void {
        $record = Employee::factory()->create();
        Contract::factory()->for($record)->create([
            'job_title' => 'Directeur MRS',
            'is_closed' => false,
            'start_date' => now()->subYear(),
            'end_date' => null,
        ]);

        $export = new EmployeeExport(Employee::query(), ['active_functions']);

        expect($export->map($record->fresh()))->toBe(['Directeur MRS']);
    });

    it('joins the functions of an employee holding several active contracts', function (): void {
        $record = Employee::factory()->create();
        Contract::factory()->for($record)->create([
            'job_title' => 'Cuisiniere',
            'is_closed' => false,
            'start_date' => now()->subYear(),
            'end_date' => null,
        ]);
        Contract::factory()->for($record)->create([
            'job_title' => 'Aide-soignante',
            'is_closed' => false,
            'start_date' => now()->subYear(),
            'end_date' => null,
        ]);

        $export = new EmployeeExport(Employee::query(), ['active_functions']);

        expect($export->map($record->fresh()))->toBe(['Cuisiniere, Aide-soignante']);
    });

    it('exports the requested functions of a candidate', function (): void {
        $candidate = Employee::factory()->create(['status' => StatusEnum::APPLICATION]);
        $nurse = JobFunction::factory()->create(['name' => 'Aide-soignant']);
        Application::factory()->for($candidate)->create(['job_function_id' => $nurse->id]);
        Application::factory()->for($candidate)->create(['job_function_id' => $nurse->id]);
        Application::factory()->for($candidate)->create([
            'job_function_id' => JobFunction::factory()->create(['name' => 'Puériculteur'])->id,
        ]);

        $export = new EmployeeExport(Employee::query(), ['active_functions']);

        expect($export->map($candidate->fresh()))->toBe(['Aide-soignant, Puériculteur']);
    });

    it('exports the function typed on the candidate tab when no application names one', function (): void {
        $withoutApplication = Employee::factory()->create([
            'status' => StatusEnum::APPLICATION,
            'job_title' => 'Ouvrier polyvalent',
        ]);
        $withUnnamedApplication = Employee::factory()->create([
            'status' => StatusEnum::APPLICATION,
            'job_title' => 'Cuisinier',
        ]);
        Application::factory()->for($withUnnamedApplication)->create(['job_function_id' => null]);

        $export = new EmployeeExport(Employee::query(), ['active_functions']);

        expect($export->map($withoutApplication->fresh()))->toBe(['Ouvrier polyvalent'])
            ->and($export->map($withUnnamedApplication->fresh()))->toBe(['Cuisinier']);
    });

    it('merges the requested functions with the one typed on the candidate tab', function (): void {
        $candidate = Employee::factory()->create([
            'status' => StatusEnum::APPLICATION,
            'job_title' => 'Chauffeur',
        ]);
        Application::factory()->for($candidate)->create([
            'job_function_id' => JobFunction::factory()->create(['name' => 'Ouvrier'])->id,
        ]);

        $export = new EmployeeExport(Employee::query(), ['active_functions']);

        expect($export->map($candidate->fresh()))->toBe(['Ouvrier, Chauffeur']);
    });

    it('lists a typed function only once when it matches a requested one', function (): void {
        $candidate = Employee::factory()->create([
            'status' => StatusEnum::APPLICATION,
            'job_title' => 'Aide-soignant',
        ]);
        Application::factory()->for($candidate)->create([
            'job_function_id' => JobFunction::factory()->create(['name' => 'Aide-soignant'])->id,
        ]);

        $export = new EmployeeExport(Employee::query(), ['active_functions']);

        expect($export->map($candidate->fresh()))->toBe(['Aide-soignant']);
    });

    it('exports the rows in the order the table is sorted', function (): void {
        Employee::factory()->create(['last_name' => 'Bernard']);
        Employee::factory()->create(['last_name' => 'Albert']);
        Employee::factory()->create(['last_name' => 'Colin']);

        $component = Livewire::test(ListEmployees::class)
            ->loadTable()
            ->sortTable('last_name', 'desc')
            ->callAction('export', data: ['columns' => ['last_name']])
            ->assertHasNoActionErrors();

        $rows = xlsxRows(base64_decode((string) data_get($component->effects, 'download.content')));

        expect($rows)->toBe([['Nom'], ['Colin'], ['Bernard'], ['Albert']]);
    });

    it('requires at least one column to be selected', function (): void {
        Livewire::test(ListEmployees::class)
            ->callAction('export', data: ['columns' => []])
            ->assertHasActionErrors(['columns']);
    });

    it('streams an xlsx file', function (): void {
        Employee::factory(2)->create();

        $response = new EmployeeExport(Employee::query())->downloadXlsx('agents.xlsx');

        expect($response->headers->get('Content-Type'))
            ->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->and($response->headers->get('Content-Disposition'))
            ->toContain('agents.xlsx');

        ob_start();
        $response->sendContent();
        $content = (string) ob_get_clean();

        expect($content)->toStartWith('PK');
    });
});

describe('active contract filter', function (): void {
    it('keeps only employees with an active contract when the filter is applied', function (): void {
        $withActive = Employee::factory()->create(['last_name' => 'Actif']);
        Contract::factory()->for($withActive)->create([
            'is_closed' => false,
            'is_suspended' => false,
            'start_date' => now()->subYear(),
            'end_date' => now()->addYear(),
        ]);

        $withClosed = Employee::factory()->create(['last_name' => 'Cloture']);
        Contract::factory()->for($withClosed)->create([
            'is_closed' => true,
            'is_suspended' => false,
            'start_date' => now()->subYears(2),
            'end_date' => now()->subYear(),
        ]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('has_active_contract', true)
            ->assertCanSeeTableRecords([$withActive])
            ->assertCanNotSeeTableRecords([$withClosed]);
    });

    it('applies the filter from the query string', function (): void {
        $withActive = Employee::factory()->create(['last_name' => 'Actif']);
        Contract::factory()->for($withActive)->create([
            'is_closed' => false,
            'is_suspended' => false,
            'start_date' => now()->subYear(),
            'end_date' => now()->addYear(),
        ]);

        $withoutContract = Employee::factory()->create(['last_name' => 'Sans']);

        Livewire::withQueryParams([
            'filters' => [
                'status' => ['value' => StatusEnum::AGENT->value],
                'has_active_contract' => ['value' => '1'],
            ],
        ])
            ->test(ListEmployees::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$withActive])
            ->assertCanNotSeeTableRecords([$withoutContract]);
    });

    it('applies the filter from the query string together with the service filter', function (): void {
        $service = Service::factory()->create();
        $otherService = Service::factory()->create();

        $matching = Employee::factory()->create(['last_name' => 'Matching']);
        Contract::factory()->for($matching)->create([
            'service_id' => $service->id,
            'is_closed' => false,
            'is_suspended' => false,
            'start_date' => now()->subYear(),
            'end_date' => now()->addYear(),
        ]);

        $otherServiceEmployee = Employee::factory()->create(['last_name' => 'Autre service']);
        Contract::factory()->for($otherServiceEmployee)->create([
            'service_id' => $otherService->id,
            'is_closed' => false,
            'is_suspended' => false,
            'start_date' => now()->subYear(),
            'end_date' => now()->addYear(),
        ]);

        $expiredInService = Employee::factory()->create(['last_name' => 'Expire']);
        Contract::factory()->for($expiredInService)->create([
            'service_id' => $service->id,
            'is_closed' => true,
            'is_suspended' => false,
            'start_date' => now()->subYears(2),
            'end_date' => now()->subYear(),
        ]);

        Livewire::withQueryParams([
            'filters' => [
                'status' => ['value' => StatusEnum::AGENT->value],
                'service_id' => ['value' => (string) $service->id],
                'has_active_contract' => ['value' => '1'],
            ],
        ])
            ->test(ListEmployees::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$matching])
            ->assertCanNotSeeTableRecords([$otherServiceEmployee, $expiredInService]);
    });
});

describe('service and direction filters', function (): void {
    /**
     * The service and direction filters must be satisfied by an active contract, not by
     * any contract: an agent who left the service but is still employed elsewhere used to
     * slip through because the service and the active contract were matched independently.
     */
    it('excludes an agent whose only contract in the service is closed', function (): void {
        $service = Service::factory()->create();
        $direction = Direction::factory()->create();

        $leaver = Employee::factory()->create(['last_name' => 'Parti']);
        Contract::factory()->for($leaver)->create([
            'service_id' => $service->id,
            'direction_id' => $direction->id,
            'is_closed' => true,
            'is_suspended' => false,
            'start_date' => now()->subYears(2),
            'end_date' => now()->subYear(),
        ]);
        Contract::factory()->for($leaver)->create([
            'service_id' => Service::factory()->create()->id,
            'direction_id' => Direction::factory()->create()->id,
            'is_closed' => false,
            'is_suspended' => false,
            'start_date' => now()->subMonth(),
            'end_date' => now()->addYear(),
        ]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('service_id', $service->id)
            ->assertCanNotSeeTableRecords([$leaver]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('direction_id', $direction->id)
            ->assertCanNotSeeTableRecords([$leaver]);
    });

    it('keeps an agent whose active contract is in the service and direction', function (): void {
        $service = Service::factory()->create();
        $direction = Direction::factory()->create();

        $current = Employee::factory()->create(['last_name' => 'En poste']);
        Contract::factory()->for($current)->create([
            'service_id' => $service->id,
            'direction_id' => $direction->id,
            'is_closed' => false,
            'is_suspended' => false,
            'start_date' => now()->subYear(),
            'end_date' => now()->addYear(),
        ]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('service_id', $service->id)
            ->assertCanSeeTableRecords([$current]);

        Livewire::test(ListEmployees::class)
            ->loadTable()
            ->filterTable('direction_id', $direction->id)
            ->assertCanSeeTableRecords([$current]);
    });
});

describe('navigation', function (): void {
    /**
     * @return array<string, bool>
     */
    function hrmPersonnelNavigationActiveStates(): array
    {
        return collect(Filament::getPanel('hrm-panel')->getNavigationItems())
            ->merge(EmployeeResource::getNavigationItems())
            ->filter(fn ($item): bool => $item->getGroup() === 'Personnel')
            ->mapWithKeys(fn ($item): array => [$item->getLabel() => $item->isActive()])
            ->all();
    }

    it('highlights the navigation item matching the status filter of the list page', function (StatusEnum $status, string $expectedLabel): void {
        $this->get(ListEmployees::getUrl(parameters: [
            'filters' => ['status' => ['value' => $status->value]],
        ]))->assertOk();

        expect(array_keys(array_filter(hrmPersonnelNavigationActiveStates())))->toBe([$expectedLabel]);
    })->with([
        'agents' => [StatusEnum::AGENT, 'Agents'],
        'candidates' => [StatusEnum::APPLICATION, 'Candidats'],
        'students' => [StatusEnum::STUDENT, 'Etudiants'],
        'interns' => [StatusEnum::INTERN, 'Stagiaires'],
        'other status falls back to agents' => [StatusEnum::RETIRED, 'Agents'],
    ]);

    it('highlights the navigation item matching the status of the viewed employee', function (): void {
        $student = Employee::factory()->create(['status' => StatusEnum::STUDENT]);

        $this->get(ViewEmployee::getUrl(['record' => $student]))->assertOk();

        expect(array_keys(array_filter(hrmPersonnelNavigationActiveStates())))->toBe(['Etudiants']);
    });
});
