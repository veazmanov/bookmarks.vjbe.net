<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('saves the Open Graph description from quick add and renders the bookmark', function () {
    $user = User::create(['email' => 'reader@example.org']);
    $url = 'https://1.1.1.1/article';
    Http::fake([$url => Http::response('<meta name="description" content="Other"><meta content="Books &amp; café" property="og:description">')]);

    $this->actingAs($user)->post(route('bookmarks.store'), compact('url'))->assertRedirectToRoute('bookmarks.index');
    $this->assertDatabaseHas('bookmarks', ['user_id' => $user->id, 'url' => $url, 'name' => 'Books & café']);
    $this->get(route('bookmarks.index'))->assertOk()->assertSee('Books & café');
});

it('previews the best available text', function (string $html, ?string $expected) {
    $user = User::create(['email' => 'reader@example.org']);
    Http::fake(['*' => Http::response($html)]);
    $this->actingAs($user)->postJson(route('bookmarks.metadata'), ['url' => 'https://1.1.1.1/'])
        ->assertOk()->assertExactJson(['description' => $expected]);
})->with([
    ['<title>Page</title><meta name="description" content="Summary">', 'Summary'],
    ['<title>Page</title>', 'Page'],
    ['<body>No metadata</body>', null],
]);

it('saves private links without fetching them and rejects duplicates per user', function () {
    Http::preventStrayRequests();
    $url = 'http://127.0.0.1';
    $this->actingAs(User::create(['email' => 'reader@example.org']))->post(route('bookmarks.store'), compact('url'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('bookmarks', ['url' => $url, 'name' => null]);
    $this->post(route('bookmarks.store'), ['url' => $url.'/'])->assertSessionHasErrors('url');
    $this->actingAs(User::create(['email' => 'other@example.org']))->post(route('bookmarks.store'), ['url' => $url, 'name' => 'Mine'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('bookmarks', ['url' => $url, 'name' => 'Mine']);
    $this->assertDatabaseCount('bookmarks', 2);
    Http::assertNothingSent();
});

it('requires authentication and web URLs for metadata', function () {
    $this->postJson(route('bookmarks.metadata'))->assertUnauthorized();
    $this->actingAs(User::create(['email' => 'reader@example.org']))->postJson(route('bookmarks.metadata'), ['url' => 'file:///tmp/test'])->assertUnprocessable();
});

it('keeps a quick add when the metadata request fails', function () {
    Http::fake(['*' => Http::failedConnection()]);
    $url = 'https://1.1.1.1/unavailable';
    $this->actingAs(User::create(['email' => 'reader@example.org']))->post(route('bookmarks.store'), compact('url'))->assertRedirectToRoute('bookmarks.index');
    $this->assertDatabaseHas('bookmarks', ['url' => $url, 'name' => null]);
    Http::assertSentCount(1);
});
