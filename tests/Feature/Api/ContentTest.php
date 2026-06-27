<?php

namespace Tests\Feature\Api;

use App\Models\Gym;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_uploads_video_and_gets_signed_url(): void
    {
        Storage::fake();

        $owner = User::factory()->owner()->create();
        $gym = Gym::create(['owner_id' => $owner->id, 'name' => 'G', 'verification_status' => 'approved']);
        $owner->forceFill(['gym_id' => $gym->id])->save();

        $res = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/content/videos', [
            'title' => 'Jab drill',
            'file' => UploadedFile::fake()->create('drill.mp4', 100, 'video/mp4'),
        ])->assertCreated();

        $this->assertNotEmpty($res->json('url'));
        $this->assertDatabaseHas('workout_videos', ['gym_id' => $gym->id, 'title' => 'Jab drill']);

        $stored = \App\Models\WorkoutVideo::withoutGlobalScopes()->first()->storage_path;
        Storage::assertExists($stored);
    }

    public function test_member_cannot_upload_video(): void
    {
        $owner = User::factory()->owner()->create();
        $gym = Gym::create(['owner_id' => $owner->id, 'name' => 'G']);
        $owner->forceFill(['gym_id' => $gym->id])->save();
        $member = User::factory()->create(['gym_id' => $gym->id]);

        $this->actingAs($member, 'sanctum')->postJson('/api/v1/content/videos', [
            'title' => 'x',
            'file' => UploadedFile::fake()->create('x.mp4', 10, 'video/mp4'),
        ])->assertForbidden();
    }
}
