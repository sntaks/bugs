<?php

use App\Enums\BugStatus;
use App\Filament\Resources\Bugs\Pages\EditBug;
use App\Models\Bug;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SeveritySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;

function attachmentBug(): Bug
{
    Notification::fake();
    test()->seed([CategorySeeder::class, SeveritySeeder::class]);
    $reporter = User::factory()->create(['status' => 'active']);

    return Bug::factory()->create(['reporter_id' => $reporter->id, 'status' => BugStatus::SUBMITTED, 'duplicate_of_id' => null]);
}

test('attachments are stored on the private disk and only served through expiring signed links', function () {
    Storage::fake('public');
    $bug = attachmentBug();

    $media = $bug->addMedia(UploadedFile::fake()->image('exploit-proof.png'))->toMediaCollection('attachments');

    try {
        expect($media->disk)->toBe('local')
            ->and(Storage::disk('local')->exists($media->getPathRelativeToRoot()))->toBeTrue()
            ->and(Storage::disk('public')->allFiles())->toBe([]);

        $signedUrl = $media->getTemporaryUrl(now()->addMinutes(30));
        $this->get($signedUrl)->assertOk();
        $this->get(strtok($signedUrl, '?'))->assertForbidden();
    } finally {
        $media->delete();
    }
});

test('files that are not images or supported videos are refused', function (string $name, string $content) {
    Storage::fake('local');
    $bug = attachmentBug();

    $bug->addMedia(UploadedFile::fake()->createWithContent($name, $content))->toMediaCollection('attachments');
})->with([
    'php script' => ['shell.php', '<?php echo shell_exec($_GET["c"]);'],
    'html page' => ['phish.html', '<!DOCTYPE html><html><body><form>login</form></body></html>'],
    'svg image' => ['icon.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
])->throws(FileCannotBeAdded::class);

test('phone screen recordings in mov format are accepted', function () {
    Storage::fake('local');
    $bug = attachmentBug();

    $quickTime = "\x00\x00\x00\x14ftypqt  \x00\x00\x00\x00qt  ".str_repeat("\x00", 64);
    $media = $bug->addMedia(UploadedFile::fake()->createWithContent('recording.mov', $quickTime))->toMediaCollection('attachments');

    expect($media->mime_type)->toBe('video/quicktime');
});

test('editing a bug keeps its attachments and can add another', function () {
    Storage::fake('local');
    $bug = attachmentBug();
    $bug->reporter->assignRole('Tester');
    $bug->addMedia(UploadedFile::fake()->image('proof.png'))->toMediaCollection('attachments');
    $this->actingAs($bug->reporter->fresh());

    Livewire::test(EditBug::class, ['record' => $bug->getRouteKey()])
        ->fillForm(['title' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($bug->fresh()->title)->toBe('Renamed')
        ->and($bug->fresh()->getMedia('attachments')->pluck('name')->all())->toBe(['proof']);

    Livewire::test(EditBug::class, ['record' => $bug->getRouteKey()])
        ->set('data.bug_attachment.new', UploadedFile::fake()->image('second.png'))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($bug->fresh()->getMedia('attachments'))->toHaveCount(2);
});
