<?php

use App\Enums\BugStatus;
use App\Models\Bug;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SeveritySeeder;
use Illuminate\Support\Facades\Notification;

function reporterWithBug(BugStatus $status = BugStatus::SUBMITTED): array
{
    Notification::fake();
    test()->seed([CategorySeeder::class, SeveritySeeder::class]);

    $reporter = User::factory()->create(['status' => 'active']);
    $reporter->assignRole('Tester');

    $bug = Bug::factory()->create([
        'reporter_id' => $reporter->id,
        'status' => $status,
        'is_paid' => false,
        'duplicate_of_id' => null,
    ]);

    return [$reporter, $bug];
}

function otherTester(): User
{
    $tester = User::factory()->create(['status' => 'active']);
    $tester->assignRole('Tester');

    return $tester;
}

test('a tester cannot open another tester\'s bug', function (string $page) {
    [, $bug] = reporterWithBug();

    $this->actingAs(otherTester())->get("/console/bugs/{$bug->id}{$page}")->assertNotFound();
})->with(['view' => '', 'edit' => '/edit']);

test('a reporter can open their own bug', function () {
    [$reporter, $bug] = reporterWithBug();

    $this->actingAs($reporter)->get("/console/bugs/{$bug->id}")->assertOk();
});

test('a reporter can edit their bug only while it is still submitted', function (BugStatus $status, bool $canEdit) {
    [$reporter, $bug] = reporterWithBug($status);

    expect($reporter->can('update', $bug))->toBe($canEdit);
})->with([
    'submitted' => [BugStatus::SUBMITTED, true],
    'under review' => [BugStatus::UNDER_REVIEW, false],
    'fixed' => [BugStatus::FIXED, false],
    'paid' => [BugStatus::PAID, false],
]);

test('an admin can open and edit any bug', function () {
    [, $bug] = reporterWithBug(BugStatus::FIXED);
    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole('Admin');

    expect($admin->can('view', $bug))->toBeTrue()
        ->and($admin->can('update', $bug))->toBeTrue();
    $this->actingAs($admin)->get("/console/bugs/{$bug->id}")->assertOk();
});
