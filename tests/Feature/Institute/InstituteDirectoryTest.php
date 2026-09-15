<?php

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\Institute\Enums\InstituteStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function directory(object $test, string $query): mixed
{
    return $test->getJson('/api/v1/institute-directory?q='.rawurlencode($query));
}

it('finds set-up institutes by Bangla or English name without revealing the EIIN or contacts', function () {
    [$institute] = readyInstitute();

    directory($this, 'রূপনগর')
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id' => $institute->id,
            'name' => 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়',
            'name_en' => 'Rupnagar Government Primary School',
            'type' => 'government_primary',
            'division' => 'dhaka',
            'district' => 'dhaka',
            'upazila' => 'মিরপুর',
        ]]]);

    directory($this, 'rupnagar government')->assertOk()->assertJsonPath('data.0.id', $institute->id);
});

it('finds an institute by its exact normalised EIIN, keeping leading zeros', function (string $query) {
    [$institute] = readyInstitute(eiin: '0012345');

    directory($this, $query)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $institute->id);
})->with(['0012345', '০০১২৩৪৫', '001-2345', '০০ ১২ ৩৪৫']);

it('does not match a partial EIIN or one without its leading zeros', function (string $query) {
    readyInstitute(eiin: '0012345');

    directory($this, $query)->assertOk()->assertExactJson(['data' => []]);
})->with(['12345', '012345', '00123', '00123456']);

it('matches a one-digit EIIN because no fixed length is assumed', function () {
    [$institute] = readyInstitute(eiin: '7');

    directory($this, '৭')->assertOk()->assertJsonPath('data.0.id', $institute->id);
});

it('lists only active institutes whose setup is complete', function () {
    [$ready] = readyInstitute('01811111111', '1001', 'প্রস্তুত বিদ্যালয়', 'Ready School');
    [$notSetUp] = readyInstitute('01822222222', '1002', 'অসম্পূর্ণ বিদ্যালয়', 'Unconfirmed School');
    $notSetUp->forceFill(['setup_completed_at' => null])->save();
    [$suspended] = readyInstitute('01833333333', '1003', 'স্থগিত বিদ্যালয়', 'Suspended School');
    $suspended->forceFill(['status' => InstituteStatus::Suspended])->save();
    [$deleted] = readyInstitute('01844444444', '1004', 'মুছে ফেলা বিদ্যালয়', 'Deleted School');
    $deleted->delete();

    expect(directory($this, 'school')->assertOk()->json('data.*.id'))->toBe([$ready->id])
        ->and(directory($this, '1002')->json('data'))->toBe([])
        ->and(directory($this, '1003')->json('data'))->toBe([])
        ->and(directory($this, '1004')->json('data'))->toBe([]);
});

it('requires at least two characters unless the search is an EIIN', function () {
    $this->getJson('/api/v1/institute-directory')->assertStatus(422)->assertJsonValidationErrors('q');
    directory($this, 'র')->assertStatus(422)->assertJsonValidationErrors('q');
    directory($this, ' ')->assertStatus(422)->assertJsonValidationErrors('q');
});

it('treats LIKE wildcards literally', function () {
    readyInstitute();

    directory($this, '%%')->assertOk()->assertExactJson(['data' => []]);
    directory($this, '__')->assertOk()->assertExactJson(['data' => []]);
});
