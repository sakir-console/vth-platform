<?php

namespace App\Modules\Institute\Enums;

/**
 * "uploading" reserves a document slot before the file is written; only
 * "stored" documents are listed, downloadable and submittable.
 */
enum DocumentStatus: string
{
    case Uploading = 'uploading';
    case Stored = 'stored';
}
