@extends('layouts.app')

@section('content')
<script>
    function bookmarkSearch(bookmarks, url, description, formOpen) {
        function link(value) {
            if (!/^https?:\/\/[^\s]+$/i.test(value.trim())) return null;
            try {
                return new URL(value.trim()).href;
            } catch {
                return null;
            }
        }

        return {
            bookmarks, url, description, formOpen,
            search: '', saving: false, loading: false, edited: !!description, revision: 0,
            get candidate() { return link(this.search); },
            get isNew() {
                return this.candidate && !this.bookmarks.some(b => link(b.url) === this.candidate);
            },
            matches(bookmark) {
                return this.candidate
                    ? link(bookmark.url) === this.candidate
                    : bookmark.text.includes(this.search.trim().toLowerCase());
            },
            get visibleCount() { return this.bookmarks.filter(b => this.matches(b)).length; },
            async lookup(value) {
                const revision = ++this.revision;
                if (!this.edited) this.description = '';
                this.loading = !!link(value) && !this.edited;
                if (!this.loading) return;
                await new Promise(resolve => setTimeout(resolve, 300));
                if (revision !== this.revision || this.edited) return;
                try {
                    const response = await fetch(@js(route('bookmarks.metadata')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify({url: value.trim()}),
                    });
                    if (!response.ok) return;
                    const data = await response.json();
                    if (revision === this.revision && !this.edited) this.description = data.description ?? '';
                } catch {
                    // The bookmark can still be saved without a description.
                } finally {
                    if (revision === this.revision) this.loading = false;
                }
            },
        };
    }
</script>
@php
    $items = $bookmarks->map(fn ($b) => [
        'url' => $b->url,
        'text' => Str::lower(($b->name ?: '').' '.$b->displayUrl().' '.$b->tags->pluck('name')->implode(' ')),
    ]);
@endphp
<div class="max-w-5xl mx-auto px-6 py-10" x-data="bookmarkSearch(@js($items), @js(old('url', '')), @js(old('name') ?? ''), @js($errors->any()))">

    @if (session('status') === 'bookmark-saved')
        <div class="mb-4 text-sm text-green-600 dark:text-green-400">Saved.</div>
    @elseif (session('status') === 'bookmark-updated')
        <div class="mb-4 text-sm text-green-600 dark:text-green-400">Updated.</div>
    @elseif (session('status') === 'bookmark-deleted')
        <div class="mb-4 text-sm text-green-600 dark:text-green-400">Deleted.</div>
    @endif

    {{-- Big, central search — filters instantly as you type, no reload --}}
    <div class="mb-10">
        <input
            type="text"
            x-model="search"
            @keydown.enter.prevent="if (isNew && !saving) $refs.quick.requestSubmit()"
            @input="if (formOpen && $event.target.value.trim()) formOpen = false"
            placeholder="Search or paste a link…"
            class="w-full text-2xl sm:text-3xl font-medium text-center bg-transparent border-0 border-b-2 border-gray-200 dark:border-gray-800 focus:border-gray-900 dark:focus:border-gray-100 focus:ring-0 outline-none px-1 py-4 placeholder:text-gray-300 dark:placeholder:text-gray-700 transition-colors"
            autofocus
        >
    </div>

    <div class="flex items-center justify-between mb-6">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            <span x-text="visibleCount"></span>
            <span x-text="visibleCount === 1 ? 'bookmark' : 'bookmarks'"></span>
        </p>

        <form x-ref="quick" method="POST" action="{{ route('bookmarks.store') }}"
            @submit="if (!isNew || saving) $event.preventDefault(); else saving = true">
            @csrf
            <input type="hidden" name="url" :value="search.trim()">
            <button type="submit" :disabled="saving"
                @click="if (!isNew) { $event.preventDefault(); formOpen = !formOpen }"
                class="text-sm font-medium px-4 py-2 rounded-full bg-gray-900 text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900 dark:hover:bg-white transition-colors"
                x-text="saving ? 'Saving…' : isNew ? 'Add new' : formOpen ? 'Cancel' : '+ New Bookmark'">
                + New Bookmark
            </button>
        </form>
    </div>

    {{-- New bookmark form — hidden until "New Bookmark" is pressed --}}
    <div x-show="formOpen" x-cloak x-transition class="mb-10 p-5 rounded-xl border border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-900">
        <form method="POST" action="{{ route('bookmarks.store') }}" class="grid gap-3 sm:grid-cols-2">
            @csrf
            <input type="url" name="url" placeholder="https://…" x-model="url" @input="lookup($event.target.value)" required
                class="px-3 py-2 rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 focus:ring-gray-900 dark:focus:ring-gray-100">
            <input type="text" name="name" x-model="description" @input="edited = true; loading = false"
                :placeholder="loading ? 'Looking up description…' : 'Description (optional)'"
                class="px-3 py-2 rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 focus:ring-gray-900 dark:focus:ring-gray-100">

            {{-- Tag chip input: typing a comma or pressing Enter turns the
                 current text into a chip immediately (or picks the
                 highlighted autocomplete suggestion if there is one);
                 backspace on an empty field removes the last chip. The
                 hidden input carries the comma-joined list under the same
                 "tags" name the controller already parses. --}}
            <div
                x-data="tagInput([], @js($availableTags))"
                class="sm:col-span-2 flex flex-wrap items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-800 px-2 py-1.5 focus-within:ring-2 focus-within:ring-gray-900 dark:focus-within:ring-gray-100"
            >
                <template x-for="(tag, index) in tags" :key="tag">
                    <span class="inline-flex items-center gap-1 text-xs pl-2 pr-1 py-1 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">
                        <span x-text="tag"></span>
                        <button type="button" @click="removeTag(index)" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-100" aria-label="Remove tag">&times;</button>
                    </span>
                </template>
                <div class="relative flex-1 min-w-[6rem]">
                    <input
                        type="text"
                        x-model="draft"
                        @keydown.enter.prevent="selectHighlighted()"
                        @keydown.comma.prevent="selectHighlighted()"
                        @keydown.down.prevent="moveHighlight(1)"
                        @keydown.up.prevent="moveHighlight(-1)"
                        @keydown.escape="draft = ''; highlightedIndex = -1"
                        @keydown.backspace="removeLastTag()"
                        @blur="addTag()"
                        placeholder="Tags…"
                        class="w-full bg-transparent border-0 p-0 text-sm focus:ring-0 dark:text-gray-100 placeholder:text-gray-400 dark:placeholder:text-gray-600"
                        autocomplete="off"
                    >
                    <ul
                        x-show="suggestions.length > 0"
                        x-cloak
                        class="absolute z-10 mt-1 w-48 max-h-40 overflow-auto rounded-md border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg text-sm"
                    >
                        <template x-for="(name, i) in suggestions" :key="name">
                            <li
                                @mousedown.prevent="addTag(name)"
                                :class="i === highlightedIndex ? 'bg-gray-100 dark:bg-gray-700' : ''"
                                class="px-3 py-1.5 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200"
                                x-text="name"
                            ></li>
                        </template>
                    </ul>
                </div>
                <input type="hidden" name="tags" :value="tags.join(',')">
            </div>

            @error('url')<p class="text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
            @error('name')<p class="text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
            @error('tags')<p class="text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror

            <button type="submit" :disabled="loading" class="sm:col-span-2 justify-self-start px-4 py-2 rounded-lg bg-gray-900 text-white text-sm font-medium hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900 dark:hover:bg-white transition-colors">
                Save bookmark
            </button>
        </form>
    </div>

    {{-- Grid of cards. All are rendered; matching search just toggles visibility --}}
    @if ($bookmarks->isEmpty())
        <div class="text-center text-gray-400 dark:text-gray-600 py-20">
            No bookmarks yet — add your first one above.
        </div>
    @else
        <div x-show="visibleCount === 0 && !isNew" x-cloak class="text-center text-gray-400 dark:text-gray-600 py-20">
            No bookmarks match that search.
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($bookmarks as $bookmark)
                @include('bookmarks._card', ['itemIndex' => $loop->index, 'bookmark' => $bookmark, 'availableTags' => $availableTags])
            @endforeach
        </div>
    @endif
</div>
@endsection
