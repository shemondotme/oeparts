@php
    $statePath = $getStatePath();
    $preview = $getPreview();
    $isDisabled = $isDisabled();
    $pickerConfig = [
        'browseUrl' => route('admin.media.browse'),
        'kinds' => $getKinds(),
        'storesPath' => $getStoresPath(),
        'defaultFolder' => $getDefaultFolderId(),
        'upload' => $getUploadConfig(),
        'preview' => $preview,
    ];
@endphp

@once
    <style>
        .mp-box { display: flex; align-items: center; gap: .85rem; padding: .6rem; border: 1px solid var(--color-border-subtle, #e5e7eb); border-radius: .7rem; background: var(--color-bg-inset, #f3f4f6); }
        .mp-thumb { width: 4.5rem; height: 4.5rem; flex: none; border-radius: .55rem; overflow: hidden; display: flex; align-items: center; justify-content: center; background: var(--color-bg-surface, #fff); border: 1px solid var(--color-border-subtle, #e5e7eb); }
        .mp-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .mp-name { font-size: .85rem; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 18rem; }
        .mp-hint { font-size: .75rem; color: var(--color-text-muted, #6b7280); }
        .mp-btn { display: inline-flex; align-items: center; gap: .3rem; padding: .35rem .75rem; border-radius: .5rem; font-size: .8rem; font-weight: 600; border: 1px solid var(--color-border-subtle, #d1d5db); background: var(--color-bg-surface, #fff); color: var(--color-text-primary, #111827); cursor: pointer; }
        .mp-btn:hover { filter: brightness(.97); }
        .mp-btn.primary { background: var(--primary-600, #4f46e5); border-color: var(--primary-600, #4f46e5); color: #fff; }
        .mp-btn.danger { color: var(--danger-600, #dc2626); }
        .mp-modal { position: fixed; inset: 0; z-index: 70; display: flex; align-items: center; justify-content: center; background: rgba(0,0,0,.5); padding: 1rem; }
        .mp-dialog { width: min(62rem, 100%); height: min(40rem, 92vh); display: grid; grid-template-rows: auto minmax(0,1fr) auto; background: var(--color-bg-surface, #fff); color: var(--color-text-primary, #111827); border-radius: .9rem; border: 1px solid var(--color-border-subtle, #e5e7eb); overflow: hidden; position: relative; }
        .mp-head { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; padding: .7rem .9rem; border-bottom: 1px solid var(--color-border-subtle, #e5e7eb); }
        .mp-head input[type=search] { flex: 1 1 12rem; padding: .38rem .6rem; border-radius: .5rem; border: 1px solid var(--color-border-subtle, #d1d5db); background: var(--color-bg-inset, #f3f4f6); color: inherit; font-size: .85rem; }
        .mp-body { display: grid; grid-template-columns: 13rem minmax(0,1fr); min-height: 0; }
        @media (max-width: 700px) { .mp-body { grid-template-columns: 1fr; } .mp-tree { display: none; } }
        .mp-tree { overflow: auto; padding: .5rem; border-right: 1px solid var(--color-border-subtle, #e5e7eb); }
        .mp-tree button { display: block; width: 100%; text-align: left; padding: .3rem .5rem; border: 0; border-radius: .4rem; background: transparent; color: inherit; font-size: .82rem; cursor: pointer; }
        .mp-tree button:hover { background: var(--color-bg-inset, #f3f4f6); }
        .mp-tree button.on { background: color-mix(in srgb, var(--primary-600, #4f46e5) 14%, transparent); color: var(--primary-600, #4f46e5); font-weight: 600; }
        .mp-files { overflow: auto; padding: .75rem; }
        .mp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(112px, 1fr)); gap: .6rem; }
        .mp-item { border: 1px solid var(--color-border-subtle, #e5e7eb); border-radius: .6rem; overflow: hidden; background: var(--color-bg-surface, #fff); cursor: pointer; padding: 0; text-align: left; color: inherit; }
        .mp-item:hover { outline: 2px solid var(--primary-600, #4f46e5); }
        .mp-item .t { aspect-ratio: 1/1; display: flex; align-items: center; justify-content: center; background: var(--color-bg-inset, #f3f4f6); }
        .mp-item img { width: 100%; height: 100%; object-fit: cover; }
        .mp-item .n { padding: .25rem .4rem; font-size: .7rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .mp-foot { display: flex; justify-content: space-between; align-items: center; gap: .5rem; padding: .55rem .9rem; border-top: 1px solid var(--color-border-subtle, #e5e7eb); font-size: .78rem; color: var(--color-text-muted, #6b7280); }
        .mp-drop { position: absolute; inset: 0; z-index: 5; display: flex; align-items: center; justify-content: center; border: 3px dashed var(--primary-600, #4f46e5); border-radius: .9rem; background: color-mix(in srgb, var(--color-bg-surface, #fff) 88%, transparent); font-weight: 700; color: var(--primary-600, #4f46e5); pointer-events: none; }
        .mp-err { color: var(--danger-600, #dc2626); font-size: .78rem; }
    </style>
    <script src="{{ asset('admin-media/media-upload.js') }}?v=1" data-navigate-once></script>
    <script>
        window.oeMediaPicker = window.oeMediaPicker || function (cfg, entangled) {
            return {
                state: entangled,
                preview: cfg.preview,
                open: false, loading: false, dragOver: false, error: '',
                folders: [], files: [], crumbs: [], folder: null, q: '', page: 1, lastPage: 1, total: 0,
                uploads: [], seq: 0, timer: null,

                openPicker() {
                    this.error = '';
                    if (this.folder === null && cfg.defaultFolder && !this.opened) this.folder = cfg.defaultFolder;
                    this.opened = true;
                    this.open = true;
                    this.load();
                },

                async load() {
                    this.loading = true;
                    const p = new URLSearchParams();
                    if (this.folder) p.set('folder', this.folder);
                    if (this.q) p.set('q', this.q);
                    p.set('page', this.page);
                    cfg.kinds.forEach((k) => p.append('kinds[]', k));
                    try {
                        const res = await fetch(cfg.browseUrl + '?' + p.toString(), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                        if (!res.ok) throw new Error('Could not load the library (' + res.status + ').');
                        const d = await res.json();
                        this.folders = d.folders; this.files = d.files; this.crumbs = d.crumbs;
                        this.page = d.page; this.lastPage = d.last_page; this.total = d.total;
                    } catch (e) { this.error = e.message; }
                    this.loading = false;
                },

                search() { clearTimeout(this.timer); this.timer = setTimeout(() => { this.page = 1; this.load(); }, 350); },
                goFolder(id) { this.folder = id; this.page = 1; this.load(); },
                goPage(n) { this.page = Math.min(Math.max(1, n), this.lastPage); this.load(); },

                choose(f) {
                    this.state = cfg.storesPath ? f.path : f.id;
                    this.preview = { url: f.url, name: f.name, kind: f.kind };
                    this.open = false;
                },
                clear() { this.state = cfg.storesPath ? '' : null; this.preview = null; },

                pickFiles(e) { this.enqueue([...e.target.files]); e.target.value = ''; },
                dropFiles(e) { this.dragOver = false; if (e.dataTransfer && e.dataTransfer.files.length) this.enqueue([...e.dataTransfer.files]); },

                async enqueue(files) {
                    this.error = '';
                    const done = [];
                    for (const file of files) {
                        const u = { id: ++this.seq, name: file.name, size: file.size, file, folderId: this.folder || cfg.defaultFolder, pct: 0, state: 'queued', error: '' };
                        this.uploads.push(u);
                        const media = await OeMediaUploader.upload(this.uploads[this.uploads.length - 1], cfg.upload);
                        if (media) done.push(media); else this.error = u.name + ': ' + (this.uploads.find((x) => x.id === u.id) || u).error;
                    }
                    this.uploads = [];
                    await this.load();
                    // A single successful upload is chosen straight away (the WordPress behaviour).
                    if (done.length === 1 && !this.error) {
                        const m = done[0];
                        this.choose({ id: m.id, path: m.file_path, url: m.file_url, name: m.title || m.file_name, kind: m.kind });
                    }
                },

                human(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : (b >= 1024 ? Math.round(b / 1024) + ' KB' : b + ' B'); },
            };
        };
    </script>
@endonce

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div x-data="oeMediaPicker(@js($pickerConfig), $wire.$entangle('{{ $statePath }}'))" x-on:keydown.escape.window="open = false">
        <div class="mp-box">
            <div class="mp-thumb">
                <template x-if="preview && (preview.kind === 'image' || !preview.kind)">
                    <img :src="preview.url" alt="">
                </template>
                <template x-if="preview && preview.kind && preview.kind !== 'image'">
                    <x-filament::icon icon="heroicon-o-document-text" style="width:2rem;height:2rem;opacity:.6" />
                </template>
                <template x-if="!preview">
                    <x-filament::icon icon="heroicon-o-photo" style="width:2rem;height:2rem;opacity:.35" />
                </template>
            </div>
            <div style="min-width:0">
                <div class="mp-name" x-text="preview ? preview.name : 'Nothing selected'"></div>
                @unless($isDisabled)
                    <div style="display:flex;gap:.4rem;margin-top:.4rem;flex-wrap:wrap">
                        <button type="button" class="mp-btn primary" x-on:click="openPicker()">
                            <span x-text="preview ? 'Change' : 'Choose from library'"></span>
                        </button>
                        <button type="button" class="mp-btn danger" x-show="preview" x-cloak x-on:click="clear()">Remove</button>
                    </div>
                @endunless
            </div>
        </div>

        <template x-teleport="body">
            <div class="mp-modal" x-show="open" x-cloak x-on:click.self="open = false"
                 x-on:dragover.prevent="if ([...($event.dataTransfer?.types || [])].includes('Files')) dragOver = true"
                 x-on:dragleave="if (!$event.relatedTarget) dragOver = false"
                 x-on:drop.prevent="dropFiles($event)">
                <div class="mp-dialog">
                    <div class="mp-drop" x-show="dragOver" x-cloak>Drop to upload</div>

                    <div class="mp-head">
                        <strong>Media library</strong>
                        <input type="search" placeholder="Search…" x-model="q" x-on:input="search()">
                        <label class="mp-btn" style="margin:0">
                            <x-filament::icon icon="heroicon-o-arrow-up-tray" style="width:1rem;height:1rem" /> Upload
                            <input type="file" multiple style="display:none" x-on:change="pickFiles($event)">
                        </label>
                        <button type="button" class="mp-btn" x-on:click="open = false">Close</button>
                    </div>

                    <div class="mp-body">
                        <div class="mp-tree">
                            <button type="button" :class="{ on: folder === null }" x-on:click="goFolder(null)">All media</button>
                            <template x-for="f in folders" :key="f.id">
                                <button type="button" :class="{ on: folder === f.id }" :style="'padding-left:' + (0.5 + f.depth * 0.8) + 'rem'" x-on:click="goFolder(f.id)" x-text="f.name"></button>
                            </template>
                        </div>
                        <div class="mp-files">
                            <div class="mp-err" x-show="error" x-text="error" style="margin-bottom:.5rem"></div>
                            <template x-for="u in uploads" :key="u.id">
                                <div class="mp-hint" style="margin-bottom:.3rem"><span x-text="u.name"></span> — <span x-text="u.state === 'error' ? u.error : u.pct + '%'"></span></div>
                            </template>
                            <div class="mp-hint" x-show="loading">Loading…</div>
                            <div class="mp-hint" x-show="!loading && files.length === 0" style="padding:2rem;text-align:center">
                                No files here. Drop files anywhere in this window, or press Upload.
                            </div>
                            <div class="mp-grid">
                                <template x-for="f in files" :key="f.id">
                                    <button type="button" class="mp-item" x-on:click="choose(f)" :title="f.name">
                                        <div class="t">
                                            <template x-if="f.kind === 'image'"><img :src="f.url" :alt="f.alt || ''" loading="lazy"></template>
                                            <template x-if="f.kind !== 'image'">
                                                <x-filament::icon icon="heroicon-o-document-text" style="width:2rem;height:2rem;opacity:.5" />
                                            </template>
                                        </div>
                                        <div class="n" x-text="f.name"></div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div class="mp-foot">
                        <span><span x-text="total"></span> file(s)</span>
                        <span style="display:flex;gap:.4rem;align-items:center" x-show="lastPage > 1">
                            <button type="button" class="mp-btn" x-on:click="goPage(page - 1)" :disabled="page <= 1">Previous</button>
                            <span>Page <span x-text="page"></span> of <span x-text="lastPage"></span></span>
                            <button type="button" class="mp-btn" x-on:click="goPage(page + 1)" :disabled="page >= lastPage">Next</button>
                        </span>
                    </div>
                </div>
            </div>
        </template>
    </div>
</x-dynamic-component>
