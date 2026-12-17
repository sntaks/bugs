<?php

namespace App\Filament\Resources\Bugs\Schemas;

use App\Models\Bug;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;

/**
 * The one upload field for bug attachments; limits come from the Bug model.
 */
class BugAttachmentUpload
{
    public static function make(string $name = 'bug_attachment'): SpatieMediaLibraryFileUpload
    {
        return SpatieMediaLibraryFileUpload::make($name)
            ->multiple()
            ->disk(Bug::ATTACHMENT_DISK)
            ->visibility('private')
            ->collection('attachments')
            ->maxFiles(Bug::ATTACHMENT_MAX_FILES)
            ->maxSize(Bug::ATTACHMENT_MAX_SIZE_KB)
            ->acceptedFileTypes(Bug::ATTACHMENT_TYPES)
            ->helperText('Up to 5 files, 20 MB each. Images (JPEG, PNG, GIF, WebP) and videos (MP4, MOV, AVI, WMV). Compress long screen recordings.');
    }
}
