<?php

use App\Enums\BugStatus;
use App\Filament\Resources\Bugs\Pages\ViewBug;
use App\Models\Bug;
use App\Models\Category;
use App\Models\Severity;
use App\Models\User;
use App\Services\PayoutBudgetService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SeveritySeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function triageBug(string $category = 'UI/UX', string $severity = 'P3 - Low'): Bug
{
    Notification::fake();
    test()->seed([CategorySeeder::class, SeveritySeeder::class]);
    $reporter = User::factory()->create(['status' => 'active']);
    $reporter->assignRole('Tester');

    return Bug::factory()->create([
        'reporter_id' => $reporter->id,
        'category_id' => Category::query()->where('name', $category)->value('id'),
        'severity_id' => Severity::query()->where('name', $severity)->value('id'),
        'status' => BugStatus::SUBMITTED,
        'is_paid' => false,
        'duplicate_of_id' => null,
    ]);
}

function viewBugAs(string $role, Bug $bug)
{
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($role);
    Filament::setCurrentPanel('admin');
    test()->actingAs($user);

    return Livewire::test(ViewBug::class, ['record' => $bug->getRouteKey()]);
}

test('an admin accepts a bug with a confirmed category, severity and reward, and that reward is what gets paid', function () {
    $bug = triageBug();
    $security = Category::query()->where('name', 'Security')->value('id');
    $high = Severity::query()->where('name', 'P1 - High')->value('id');

    viewBugAs('Admin', $bug)
        ->callAction('accept_bug', ['category_id' => $security, 'severity_id' => $high, 'final_amount' => 650])
        ->assertHasNoFormErrors();

    $bug->refresh();
    expect($bug->status)->toBe(BugStatus::VALIDATED)
        ->and($bug->category_id)->toBe($security)
        ->and($bug->final_amount)->toBe('650.00')
        ->and($bug->reward_confirmed_at)->not->toBeNull()
        ->and($bug->markPaid(app(PayoutBudgetService::class)))->toBe(650.0);
});

test('a reward outside the category range is refused', function (float $amount) {
    $bug = triageBug();

    viewBugAs('Admin', $bug)
        ->callAction('accept_bug', ['category_id' => $bug->category_id, 'severity_id' => $bug->severity_id, 'final_amount' => $amount])
        ->assertHasFormErrors(['final_amount']);

    expect($bug->fresh()->status)->toBe(BugStatus::SUBMITTED);
})->with(['below the UI/UX minimum of 10' => 5, 'above the UI/UX maximum of 75' => 80]);

test('the suggested reward follows the formula but never exceeds the category maximum', function () {
    test()->seed([CategorySeeder::class, SeveritySeeder::class]);
    $critical = Severity::query()->where('name', 'P0 - Critical')->firstOrFail();

    expect(Category::query()->where('name', 'Security')->firstOrFail()->suggestedReward($critical))->toBe(400.0)
        ->and(Category::query()->where('name', 'UI/UX')->firstOrFail()->suggestedReward($critical))->toBe(40.0);

    Category::query()->where('name', 'UI/UX')->update(['base_max_amount' => 30]);
    expect(Category::query()->where('name', 'UI/UX')->firstOrFail()->suggestedReward($critical))->toBe(30.0);
});

test('editing category or severity after acceptance keeps the reward the admin confirmed', function () {
    $bug = triageBug();
    $bug->update(['final_amount' => 60, 'reward_confirmed_at' => now(), 'status' => BugStatus::VALIDATED]);

    $bug->update(['severity_id' => Severity::query()->where('name', 'P0 - Critical')->value('id')]);

    expect($bug->fresh()->final_amount)->toBe('60.00');
});

test('the reporter cannot accept their own bug or set its reward', function () {
    $bug = triageBug();
    Filament::setCurrentPanel('admin');
    $this->actingAs($bug->reporter);

    Livewire::test(ViewBug::class, ['record' => $bug->getRouteKey()])->assertActionHidden('accept_bug');
});
