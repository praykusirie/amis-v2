<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('guardians table has expected columns', function () {
    expect(Schema::hasColumns('guardians', [
        'id', 'full_name', 'phone', 'phone_e164', 'whatsapp', 'email',
        'preferred_channel', 'receive_reports', 'is_primary',
        'address', 'occupation', 'notes', 'user_id', 'created_by',
        'created_at', 'updated_at',
    ]))->toBeTrue();
});

test('guardian_student pivot has expected columns', function () {
    expect(Schema::hasColumns('guardian_student', [
        'id', 'guardian_id', 'student_id', 'relation', 'is_primary', 'receive_reports',
    ]))->toBeTrue();
});
