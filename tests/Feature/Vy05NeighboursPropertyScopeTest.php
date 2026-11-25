<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\Guest;
use App\Models\MessageThread;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\RoomType;
use App\Models\Unit;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\AvailabilityService;
use App\Support\Property\PropertyContext;
use App\Support\Property\PropertyScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ⚠️⚠️ D-VY05-NEIGHBOURS (found 2026-11-24 sweeping VY-05's own fix; fixed 2026-11-25) — THE RECORDS THAT BELONG TO A BOOKING OR ITS
// GUEST FOLLOW THE PERSON'S PROPERTIES TOO.
//
// VY-05 limited reservations, folios and the front desk to the staff member's properties. Three neighbours were still found through the
// TENANT scope only: the Inbox's guest conversations, reviews, and the group booking page. A person limited to property A read and
// answered property B's guest conversations and reviews. Each now resolves through PropertyScope; outside the allow-list a record is
// NOT FOUND — a 404, never a 403 that would confirm it exists — and is not listed.
//
// ⚠️ EVERY refusal stands beside a PERMITTED actor (CLAUDE.md #30) — the same person on their own property, and a colleague with no
//    allow-list (the whole organisation) on the far one.

uses(DatabaseTransactions::class);

/** A person scoped (by the allow-list) to ONE property of an organisation that has two. */
function vy05nScopedTo(array $s, string $propertyId, string $role): User
{
    $user = operatorUser($s, [], $role);
    DB::table('property_user')->insert(['id' => (string) Str::ulid(), 'organization_id' => $s['org']->id, 'user_id' => $user->id,
        'property_id' => $propertyId, 'created_at' => now(), 'updated_at' => now()]);

    return $user;
}

/** A confirmed booking on the organisation's SECOND property. */
function vy05nFar(array $s): array
{
    $far = secondProperty($s, 'Far House');
    $rt = RoomType::create(['property_id' => $far->id, 'name' => 'Far Std', 'kind' => 'room']);
    $unit = Unit::create(['property_id' => $far->id, 'room_type_id' => $rt->id, 'code' => 'F'.random_int(100, 999)]);
    $plan = RatePlan::create(['property_id' => $far->id, 'room_type_id' => $rt->id, 'name' => 'Flex', 'currency' => 'EUR']);
    app(AvailabilityService::class)->recompute($rt->id, '2026-09-01', '2026-09-10');
    $reservation = app(AssignmentService::class)->createBooking(
        ['property_id' => $far->id, 'currency' => 'EUR', 'check_in' => '2026-09-01', 'check_out' => '2026-09-03', 'lead_guest_id' => $s['guest']->id, 'source' => 'direct'],
        [['room_type_id' => $rt->id, 'rate_plan_id' => $plan->id, 'unit_id' => $unit->id, 'check_in' => '2026-09-01', 'check_out' => '2026-09-03', 'price_minor' => 20000, 'currency' => 'EUR']],
    );

    return compact('far', 'rt', 'unit', 'plan', 'reservation');
}

/** A confirmed booking on the scenario's OWN (first) property. */
function vy05nNear(array $s): Reservation
{
    return book($s, ['unit_id' => $s['units'][0]->id, 'price_minor' => 20000]);
}

function vy05nThread(array $s, array $attributes): MessageThread
{
    return MessageThread::create($attributes + [
        'organization_id' => $s['org']->id, 'channel' => 'manual', 'subject' => 'Conversation', 'status' => 'open', 'last_message_at' => now(),
    ]);
}

function vy05nReview(array $s, $reservation, $unit): Review
{
    return Review::create([
        'organization_id' => $s['org']->id, 'guest_id' => $s['guest']->id, 'reservation_id' => $reservation->id,
        'unit_id' => $unit->id, 'room_type_id' => $unit->room_type_id, 'rating' => 4, 'body' => 'A review for this property.', 'status' => 'pending',
    ]);
}

it('⚠️⚠️ a person limited to property A cannot open, answer or link property B\'s guest conversation — and does not see it listed', function () {
    $s = seedScenario(1);
    $far = vy05nFar($s);
    $near = vy05nNear($s);
    $farThread = vy05nThread($s, ['guest_id' => $s['guest']->id, 'reservation_id' => $far['reservation']->id, 'subject' => 'FAR-THREAD-SUBJECT']);
    $nearThread = vy05nThread($s, ['guest_id' => $s['guest']->id, 'reservation_id' => $near->id, 'subject' => 'NEAR-THREAD-SUBJECT']);
    $desk = vy05nScopedTo($s, (string) $s['property']->id, 'Hotel Manager');
    $everywhere = operatorUser($s, [], 'Hotel Manager');

    // refused: every action on the far conversation, and linking a far booking to a near one
    $this->actingAs($desk)->post(route('app.inbox.reply', $farThread->id), ['body' => 'hello'])->assertNotFound();
    foreach (['app.inbox.close', 'app.inbox.reopen', 'app.inbox.read', 'app.inbox.snooze', 'app.inbox.assign'] as $name) {
        $this->actingAs($desk)->post(route($name, $farThread->id), ['until' => 'tomorrow'])->assertNotFound();
    }
    $this->actingAs($desk)->post(route('app.inbox.link-reservation', $nearThread->id), ['reservation_id' => $far['reservation']->id])->assertNotFound();
    expect(DB::table('messages')->where('thread_id', $farThread->id)->count())->toBe(0);
    expect(DB::table('message_threads')->where('id', $nearThread->id)->value('reservation_id'))->toBe($near->id);

    // the Inbox page lists the near conversation and not the far one
    $page = $this->actingAs($desk)->get(route('app.inbox'))->assertOk();
    // (each row links to its conversation by id — the list prints no subject)
    $page->assertSee((string) $nearThread->id, false)->assertDontSee((string) $farThread->id, false);
    // opening it by id shows nothing of it: its booking's reference appears nowhere (the page echoes the asked-for id in its own
    // refresh link, so the id itself proves nothing)
    $this->actingAs($desk)->get(route('app.inbox', ['c' => $farThread->id]))->assertOk()
        ->assertDontSee((string) $far['reservation']->reference, false);
    $this->actingAs($everywhere)->get(route('app.inbox', ['c' => $farThread->id]))->assertOk()
        ->assertSee((string) $far['reservation']->reference, false);   // the control: the same page DOES show it to full access

    // PERMITTED: their own conversation — and a colleague with no allow-list sees and closes the far one
    $this->actingAs($desk)->post(route('app.inbox.close', $nearThread->id))->assertRedirect();
    $this->actingAs($everywhere)->get(route('app.inbox'))->assertOk()->assertSee((string) $farThread->id, false);
    $this->actingAs($everywhere)->post(route('app.inbox.close', $farThread->id))->assertRedirect();
    expect(DB::table('message_threads')->where('id', $farThread->id)->value('status'))->toBe('closed');
})->group('security');

it('a thread with no booking is reached through its guest\'s bookings; full access still sees a guest who never booked', function () {
    $s = seedScenario(1);
    $far = vy05nFar($s);
    $farOnlyGuest = Guest::create(['first_name' => 'Far', 'last_name' => 'Only']);
    DB::table('reservations')->where('id', $far['reservation']->id)->update(['lead_guest_id' => $farOnlyGuest->id]);
    $noBooking = Guest::create(['first_name' => 'Never', 'last_name' => 'Booked']);
    $farGuestThread = vy05nThread($s, ['guest_id' => $farOnlyGuest->id]);
    $loneThread = vy05nThread($s, ['guest_id' => $noBooking->id]);
    $desk = vy05nScopedTo($s, (string) $s['property']->id, 'Hotel Manager');

    $this->actingAs($desk)->post(route('app.inbox.close', $farGuestThread->id))->assertNotFound();
    $this->actingAs($desk)->post(route('app.inbox.close', $loneThread->id))->assertNotFound();

    $everywhere = operatorUser($s, [], 'Hotel Manager');
    $this->actingAs($everywhere)->post(route('app.inbox.close', $loneThread->id))->assertRedirect();
    expect(DB::table('message_threads')->where('id', $loneThread->id)->value('status'))->toBe('closed');
})->group('security');

it('⚠️ a person limited to property A cannot start a conversation with a guest who has no booking on it', function () {
    $s = seedScenario(1);
    $far = vy05nFar($s);
    $farOnlyGuest = Guest::create(['first_name' => 'Far', 'last_name' => 'Guest']);
    DB::table('reservations')->where('id', $far['reservation']->id)->update(['lead_guest_id' => $farOnlyGuest->id]);
    $desk = vy05nScopedTo($s, (string) $s['property']->id, 'Hotel Manager');

    $this->actingAs($desk)->post(route('app.inbox.start'), ['guest_id' => $farOnlyGuest->id, 'body' => 'hi'])->assertNotFound();
    expect(MessageThread::query()->where('guest_id', $farOnlyGuest->id)->count())->toBe(0);

    // PERMITTED: the organisation-wide colleague starts it
    $everywhere = operatorUser($s, [], 'Hotel Manager');
    $this->actingAs($everywhere)->post(route('app.inbox.start'), ['guest_id' => $farOnlyGuest->id, 'body' => 'hi'])->assertRedirect();
    expect(MessageThread::query()->where('guest_id', $farOnlyGuest->id)->count())->toBe(1);
})->group('security');

it('⚠️⚠️ a person limited to property A cannot see or moderate property B\'s reviews', function () {
    $s = seedScenario(1);
    $far = vy05nFar($s);
    $near = vy05nNear($s);
    $farReview = vy05nReview($s, $far['reservation'], $far['unit']);
    $nearReview = vy05nReview($s, $near, $s['units'][0]);
    DB::table('reviews')->where('id', $farReview->id)->update(['body' => 'FAR-REVIEW-BODY']);
    DB::table('reviews')->where('id', $nearReview->id)->update(['body' => 'NEAR-REVIEW-BODY']);
    $desk = vy05nScopedTo($s, (string) $s['property']->id, 'Hotel Manager');

    $this->actingAs($desk)->get(route('app.reviews', ['filter' => 'all']))->assertOk()
        ->assertSee('NEAR-REVIEW-BODY', false)->assertDontSee('FAR-REVIEW-BODY', false);
    foreach (['app.reviews.publish', 'app.reviews.reject'] as $name) {
        $this->actingAs($desk)->post(route($name, $farReview->id))->assertNotFound();
    }
    $this->actingAs($desk)->post(route('app.reviews.respond', $farReview->id), ['response' => 'Thanks'])->assertNotFound();
    expect(DB::table('reviews')->where('id', $farReview->id)->value('status'))->toBe('pending');

    // PERMITTED: their own property's review, and the organisation-wide colleague on the far one
    $this->actingAs($desk)->post(route('app.reviews.publish', $nearReview->id))->assertRedirect();
    $everywhere = operatorUser($s, [], 'Hotel Manager');
    $this->actingAs($everywhere)->post(route('app.reviews.publish', $farReview->id))->assertRedirect();
    expect(DB::table('reviews')->where('id', $farReview->id)->value('status'))->toBe('published');
})->group('security');

it('the scope finds a group booking only on the person\'s properties — and fails closed with no context', function () {
    $s = seedScenario(1);
    $far = secondProperty($s, 'Far Group House');
    $farGroup = Group::create(['property_id' => $far->id, 'name' => 'Far Wedding', 'billing_mode' => 'individual']);
    $nearGroup = Group::create(['property_id' => $s['property']->id, 'name' => 'Near Wedding', 'billing_mode' => 'individual']);
    $context = app(PropertyContext::class);
    $scope = app(PropertyScope::class);

    $context->activate([(string) $s['property']->id], (string) $s['property']->id);
    expect($scope->limited())->toBeTrue();
    expect($scope->group((string) $farGroup->id))->toBeNull();
    expect($scope->group((string) $nearGroup->id)?->id)->toBe($nearGroup->id);

    $context->activate([(string) $s['property']->id, (string) $far->id], PropertyContext::ALL);
    expect($scope->limited())->toBeFalse();
    expect($scope->group((string) $farGroup->id)?->id)->toBe($farGroup->id);

    // ⚠️ FAIL CLOSED: no context at all finds nothing — never "everything"
    $context->deactivate();
    expect($scope->limited())->toBeTrue();
    expect(fn () => $scope->thread((string) vy05nThread($s, ['guest_id' => $s['guest']->id])->id))->toThrow(ModelNotFoundException::class);
});
