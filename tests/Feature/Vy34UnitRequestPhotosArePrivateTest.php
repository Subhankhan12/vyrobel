<?php

declare(strict_types=1);

use App\Http\Controllers\PublicMediaController;
use App\Models\Media;
use App\Models\UnitRequest;
use App\Support\Media\OperationsPhotos;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// ⚠️⚠️ D-VY34-UNIT-REQUEST-PHOTOS (found 2026-11-25 with VY-34; fixed the same day) — AN OWNER'S "ADD A UNIT" PHOTOS ARE PRIVATE.
//
// The photos an owner sends with an add-a-unit request are pictures of their own home, before any listing exists. They were stored on the
// PUBLIC disk and served at `/media/unit-request-photos/…` to anyone with the address. They now live on the private disk and open only
// through the signed-in route VY-34 built (`app.photos.show`), for back-office staff who may see unit requests (`units.view`) — the
// Unit requests page's own gate. A room type's photos share the collection NAME (`photos`) and stay public: the owner type decides.

uses(DatabaseTransactions::class);

function vy34urPhoto(array $s): Media
{
    $request = UnitRequest::create(['owner_id' => ownUnit($s['units'][0])->id, 'requested_name' => 'Villa by the sea', 'status' => 'pending']);
    $upload = UploadedFile::fake()->image('home.jpg', 40, 40);

    return OperationsPhotos::store($upload, $request, OperationsPhotos::UNIT_REQUEST_COLLECTION, 'unit-request-photos', 'Villa by the sea photo');
}

it('⚠️⚠️ a request photo is on the PRIVATE disk, its only address is the signed-in route, and /media no longer serves that folder', function () {
    Storage::fake('local');
    Storage::fake('public');
    $s = seedScenario(1);
    $media = vy34urPhoto($s);

    expect((string) $media->disk)->toBe('local')
        ->and($media->url)->toBe(route('app.photos.show', $media->id));

    $this->get(route('app.photos.show', $media->id))->assertRedirect(route('login'));   // signed out → sign in, never the image

    // even a copy that IS on the public disk under that folder (uploaded before the fix) is not served at /media
    Storage::disk('public')->put($media->path, (string) Storage::disk('local')->get($media->path));
    $this->get('/media/'.$media->path)->assertNotFound();
    expect(PublicMediaController::SERVED_DIRECTORIES)->not->toContain('unit-request-photos')
        ->and(PublicMediaController::NOT_SERVED)->toHaveKey('unit-request-photos');
});

it('⚠️ ALLOW only who may see unit requests: a manager gets the image (private, no-store); a role without units.view (the Accountant) gets a 404', function () {
    Storage::fake('local');
    $s = seedScenario(1);
    $media = vy34urPhoto($s);

    $ok = $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->get(route('app.photos.show', $media->id))->assertOk();
    expect($ok->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and((string) $ok->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and((string) $ok->headers->get('Cache-Control'))->not->toContain('public');

    $this->actingAs(operatorUser($s, [], 'Accountant'))->get(route('app.photos.show', $media->id))->assertNotFound();   // holds no units.view
});

it('another organisation\'s request photo is NOT FOUND, and a ROOM TYPE\'s photo (same collection name) is not served by this route', function () {
    Storage::fake('local');
    $mine = seedScenario(1);
    $other = seedScenario(1);
    $theirs = vy34urPhoto($other);

    app(TenantContext::class)->set($mine['org']->id);
    $this->actingAs(operatorUser($mine, [], 'Hotel Manager'))->get(route('app.photos.show', $theirs->id))->assertNotFound();

    $roomPhoto = Media::create(['mediable_type' => $mine['roomType']->getMorphClass(), 'mediable_id' => $mine['roomType']->id, 'collection' => 'photos',
        'disk' => 'public', 'path' => 'room-photos/x/y.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
    expect(OperationsPhotos::isOperations($roomPhoto))->toBeFalse();
    $this->actingAs(operatorUser($mine, [], 'Hotel Manager'))->get(route('app.photos.show', $roomPhoto->id))->assertNotFound();
});
