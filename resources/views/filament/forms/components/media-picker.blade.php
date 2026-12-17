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
        .mp-box { display: flex; align-items: center; gap: .9rem; padding: .7rem; border: 1px dashed var(--color-border-subtle, #d1d5db); border-radius: .8rem; background: var(--color-bg-inset, #f3f4f6); }
        .mp-box.has { border-style: solid; }
        .mp-thumb { width: 5rem; height: 5rem; flex: none; border-radius: .65rem; overflow: hidden; display: flex; align-items: center; justify-content: center; background: var(--color-bg-surface, #fff); border: 1px solid var(--color-border-subtle, #e5e7eb); }
        .mp-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .mp-name { font-size: .88rem; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 20rem; }
        .mp-hint { font-size: .76rem; color: var(--color-text-muted, #6b7280); }
        .mp-btn { display: inline-flex; align-items: center; justify-content: center; gap: .35rem; height: 2.2rem; padding: 0 .85rem; border-radius: .55rem; font-size: .82rem; font-weight: 600; border: 1px solid var(--color-border-subtle, #d1d5db); background: var(--color-bg-surface, #fff); color: var(--color-text-primary, #111827); cursor: pointer; white-space: nowrap; transition: background .12s, filter .12s; }
        .mp-btn:hover { background: var(--color-bg-inset, #f3f4f6); }
        .mp-btn:disabled { opacity: .45; cursor: not-allowed; }
        .mp-btn:focus-visible { outline: 2px solid var(--primary-600, #4f46e5); outline-offset: 2px; }
        .mp-btn.primary { background: var(--primary-600, #4f46e5); border-color: var(--primary-600, #4f46e5); color: #fff; }
        .mp-btn.primary:hover { filter: brightness(1.1); background: var(--primary-600, #4f46e5); }
        .mp-btn.danger { color: var(--danger-600, #dc2626); }
        .mp-btn.icon { width: 2.2rem; padding: 0; }
        .mp-modal { position: fixed; inset: 0; z-index: 70; display: flex; align-items: center; justify-content: center; background: rgba(15,23,42,.55); padding: 1rem; }
        .mp-dialog { width: min(64rem, 100%); height: min(42rem, 92vh); display: grid; grid-template-rows: auto minmax(0,1fr) auto; background: var(--color-bg-surface, #fff); color: var(--color-text-primary, #111827); border-radius: 1rem; border: 1px solid var(--color-border-subtle, #e5e7eb); overflow: hidden; position: relative; box-shadow: 0 24px 60px rgba(0,0,0,.3); }
        .mp-head { display: flex; flex-wrap: wrap; gap: .55rem; align-items: center; padding: .8rem 1rem; border-bottom: 1px solid var(--color-border-subtle, #e5e7eb); }
        .mp-head h3 { margin: 0 .5rem 0 0; font-size: 1.02rem; font-weight: 700; }
        .mp-search { position: relative; flex: 1 1 12rem; }
        .mp-search svg { position: absolute; left: .65rem; top: 50%; transform: translateY(-50%); width: 1rem; height: 1rem; color: var(--color-text-muted, #6b7280); pointer-events: none; }
        .mp-search input { width: 100%; height: 2.2rem; padding: 0 .7rem 0 2.1rem; border-radius: .55rem; border: 1px solid var(--color-border-subtle, #d1d5db); background: var(--color-bg-inset, #f3f4f6); color: inherit; font-size: .85rem; }
        .mp-search input:focus { border-color: var(--primary-600, #4f46e5); box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-600, #4f46e5) 30%, transparent); outline: none; }
        .mp-body { display: grid; grid-template-columns: 14rem minmax(0,1fr); min-height: 0; }
        @media (max-width: 700px) { .mp-body { grid-template-columns: 1fr; } .mp-tree { display: none; } }
        .mp-tree { overflow: auto; padding: .6rem; border-right: 1px solid var(--color-border-subtle, #e5e7eb); }
        .mp-tree button { display: flex; align-items: center; gap: .45rem; width: 100%; text-align: left; padding: .42rem .55rem; border: 0; border-radius: .5rem; background: transparent; color: inherit; font-size: .84rem; cursor: pointer; }
        .mp-tree button svg { width: 1rem; height: 1rem; flex: none; opacity: .75; }
        .mp-tree button:hover { background: var(--color-bg-inset, #f3f4f6); }
        .mp-tree button.on { background: color-mix(in srgb, var(--primary-600, #4f46e5) 13%, transparent); color: var(--primary-600, #4f46e5); font-weight: 600; }
        .mp-files { overflow: auto; padding: .9rem; }
        .mp-crumb { font-size: .8rem; color: var(--color-text-muted, #6b7280); margin-bottom: .7rem; }
        .mp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(128px, 1fr)); gap: .7rem; }
        .mp-item { position: relative; border: 1px solid var(--color-border-subtle, #e5e7eb); border-radius: .7rem; overflow: hidden; background: var(--color-bg-surface, #fff); cursor: pointer; padding: 0; text-align: left; color: inherit; transition: border-color .12s, box-shadow .12s; }
        .mp-item:hover, .mp-item:focus-visible { border-color: var(--primary-600, #4f46e5); box-shadow: 0 0 0 2px var(--primary-600, #4f46e5); outline: none; }
        .mp-item.cur { border-color: var(--primary-600, #4f46e5); box-shadow: 0 0 0 2px var(--primary-600, #4f46e5); }
        .mp-item .t { position: relative; aspect-ratio: 4/3; display: flex; align-items: center; justify-content: center; background: var(--color-bg-inset, #f3f4f6); }
        .mp-item img { width: 100%; height: 100%; object-fit: cover; }
        .mp-item .n { padding: .35rem .5rem; font-size: .74rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .mp-item .x { position: absolute; left: .4rem; bottom: .4rem; font-size: .6rem; font-weight: 700; letter-spacing: .05em; padding: .1rem .35rem; border-radius: .25rem; background: rgba(17,24,39,.72); color: #fff; }
        .mp-item .ok { position: absolute; right: .4rem; top: .4rem; width: 1.3rem; height: 1.3rem; border-radius: 999px; background: var(--primary-600, #4f46e5); color: #fff; display: flex; align-items: center; justify-content: center; font-size: .75rem; }
        .mp-foot { display: flex; justify-content: space-between; align-items: center; gap: .5rem; padding: .6rem 1rem; border-top: 1px solid var(--color-border-subtle, #e5e7eb); font-size: .78rem; color: var(--color-text-muted, #6b7280); }
        .mp-drop { position: absolute; inset: 0; z-index: 5; display: flex; align-items: center; justify-content: center; border: 3px dashed var(--primary-600, #4f46e5); border-radius: 1rem; background: color-mix(in srgb, var(--color-bg-surface, #fff) 90%, transparent); font-weight: 700; color: var(--primary-600, #4f46e5); pointer-events: none; }
        .mp-err { color: var(--danger-600, #dc2626); font-size: .8rem; background: color-mix(in srgb, var(--danger-600, #dc2626) 8%, transparent); border-radius: .5rem; padding: .45rem .65rem; }
        .mp-up { margin-bottom: .55rem; font-size: .78rem; }
        .mp-up .bar { height: .3rem; border-radius: 99px; background: var(--color-bg-inset, #f3f4f6); overflow: hidden; margin-top: .25rem; }
        .mp-up .bar i { display: block; height: 100%; background: var(--primary-600, #4f46e5); transition: width .15s; }
        .mp-empty { padding: 3rem 1rem; text-align: center; border: 2px dashed var(--color-border-subtle, #e5e7eb); border-radius: .8rem; }
    </style>
    <script src="{{ asset('admin-media/media-upload.js') }}?v=1" data-navigate-once></script>
    <script>
        window.oeMediaPicker = window.oeMediaPicker || function (cfg, entangled) {
            return {
                cfg,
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

                ext(f) { const m = /\.([A-Za-z0-9]+)$/.exec(f.path || ''); return m ? m[1].toUpperCase() : ''; },
                human(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : (b >= 1024 ? Math.round(b / 1024) + ' KB' : b + ' B'); },
            };
        };
    </script>
@endonce

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div x-data="oeMediaPicker(@js($pickerConfig), $wire.$entangle('{{ $statePath }}'))" x-on:keydown.escape.window="open = false">
        <div class="mp-box" :class="{ has: preview }">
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
                <div class="mp-name" x-text="preview ? preview.name : 'Nothing selected yet'"></div>
                <div class="mp-hint" x-show="!preview" x-cloak>Pick a file from the media library or upload a new one.</div>
                @unless($isDisabled)
                    <div style="display:flex;gap:.4rem;margin-top:.5rem;flex-wrap:wrap">
                        <button type="button" class="mp-btn primary" x-on:click="openPicker()">
                            <x-filament::icon icon="heroicon-o-photo" style="width:1rem;height:1rem" />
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
                <div class="mp-dialog" role="dialog" aria-modal="true" aria-label="Media library">
                    <div class="mp-drop" x-show="dragOver" x-cloak>Drop to upload</div>

                    <div class="mp-head">
                        <h3>Media library</h3>
                        <div class="mp-search">
                            <x-filament::icon icon="heroicon-o-magnifying-glass" />
                            <input type="search" placeholder="Search files…" aria-label="Search files" x-model="q" x-on:input="search()">
                        </div>
                        <label class="mp-btn primary" style="margin:0">
                            <x-filament::icon icon="heroicon-o-arrow-up-tray" style="width:1rem;height:1rem" /> Upload
                            <input type="file" multiple style="display:none" x-on:change="pickFiles($event)">
                        </label>
                        <button type="button" class="mp-btn icon" aria-label="Close" title="Close (Esc)" x-on:click="open = false">
                            <x-filament::icon icon="heroicon-o-x-mark" style="width:1.1rem;height:1.1rem" />
                        </button>
                    </div>

                    <div class="mp-body">
                        <div class="mp-tree">
                            <button type="button" :class="{ on: folder === null }" x-on:click="goFolder(null)">
                                <x-filament::icon icon="heroicon-o-squares-2x2" /> All media
                            </button>
                            <template x-for="f in folders" :key="f.id">
                                <button type="button" :class="{ on: folder === f.id }" :style="'padding-left:' + (0.55 + f.depth * 0.85) + 'rem'" x-on:click="goFolder(f.id)">
                                    <x-filament::icon icon="heroicon-o-folder" /> <span x-text="f.name" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                                </button>
                            </template>
                        </div>
                        <div class="mp-files">
                            <div class="mp-crumb" x-show="crumbs.length" x-cloak>
                                <span>All media</span>
                                <template x-for="c in crumbs" :key="c.id"><span> / <span x-text="c.name"></span></span></template>
                            </div>
                            <div class="mp-err" x-show="error" x-text="error" style="margin-bottom:.6rem" x-cloak></div>
                            <template x-for="u in uploads" :key="u.id">
                                <div class="mp-up">
                                    <div style="display:flex;justify-content:space-between;gap:.5rem">
                                        <span x-text="u.name" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                                        <span x-text="u.state === 'error' ? 'Failed' : u.pct + '%'"></span>
                                    </div>
                                    <div class="bar"><i :style="'width:' + u.pct + '%'"></i></div>
                                    <div class="mp-err" x-show="u.state === 'error'" x-text="u.error" style="margin-top:.3rem" x-cloak></div>
                                </div>
                            </template>
                            <div class="mp-hint" x-show="loading" x-cloak>Loading…</div>
                            <div class="mp-empty" x-show="!loading && files.length === 0" x-cloak>
                                <div style="font-weight:600;font-size:.95rem">No files here yet</div>
                                <div class="mp-hint" style="margin-top:.3rem">Drop files anywhere in this window, or press Upload.</div>
                            </div>
                            <div class="mp-grid">
                                <template x-for="f in files" :key="f.id">
                                    <button type="button" class="mp-item" :class="{ cur: (cfg.storesPath ? f.path : f.id) === state }" x-on:click="choose(f)" :title="f.name">
                                        <div class="t">
                                            <template x-if="f.kind === 'image'"><img :src="f.url" :alt="f.alt || ''" loading="lazy"></template>
                                            <template x-if="f.kind !== 'image'">
                                                <x-filament::icon icon="heroicon-o-document-text" style="width:2rem;height:2rem;opacity:.5" />
                                            </template>
                                            <span class="x" x-show="f.kind !== 'image'" x-text="ext(f)" x-cloak></span>
                                            <span class="ok" x-show="(cfg.storesPath ? f.path : f.id) === state" x-cloak>✓</span>
                                        </div>
                                        <div class="n" x-text="f.name"></div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div class="mp-foot">
                        <span><span x-text="total"></span> file(s) · click a file to select it</span>
                        <span style="display:flex;gap:.4rem;align-items:center" x-show="lastPage > 1" x-cloak>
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
