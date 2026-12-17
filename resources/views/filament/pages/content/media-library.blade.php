@php
    $kindIcon = fn (?string $k) => match ($k) {
        'video' => 'heroicon-o-film',
        'archive' => 'heroicon-o-archive-box',
        'image' => 'heroicon-o-photo',
        default => 'heroicon-o-document-text',
    };
    $human = function (?int $bytes): string {
        $bytes = (int) $bytes;
        if ($bytes >= 1048576) return round($bytes / 1048576, 1).' MB';
        if ($bytes >= 1024) return round($bytes / 1024).' KB';
        return $bytes.' B';
    };
    $ext = fn (?string $name) => strtoupper(pathinfo((string) $name, PATHINFO_EXTENSION));
    $uploadConfig = app(\App\Services\MediaUploadService::class)->clientConfig();
@endphp

<x-filament-panels::page>
    <style>
        .ml { --ml-surface: var(--color-bg-surface, #fff); --ml-inset: var(--color-bg-inset, #f3f4f6); --ml-border: var(--color-border-subtle, #e5e7eb); --ml-text: var(--color-text-primary, #111827); --ml-muted: var(--color-text-muted, #6b7280); --ml-accent: var(--primary-600, #4f46e5); --ml-danger: var(--danger-600, #dc2626); --ml-ring: color-mix(in srgb, var(--ml-accent) 35%, transparent); color: var(--ml-text); }
        .ml *, .ml *::before, .ml *::after { box-sizing: border-box; }
        .ml button:focus-visible, .ml a:focus-visible { outline: 2px solid var(--ml-accent); outline-offset: 2px; }
        .ml-shell { display: grid; grid-template-columns: 260px minmax(0, 1fr); gap: 1rem; align-items: start; }
        @media (max-width: 900px) { .ml-shell { grid-template-columns: 1fr; } .ml-side { position: static !important; max-height: none !important; } }
        .ml-panel { background: var(--ml-surface); border: 1px solid var(--ml-border); border-radius: .9rem; }
        .ml-side { padding: .65rem; position: sticky; top: 4.5rem; max-height: calc(100vh - 6rem); overflow: auto; }
        .ml-side-head { display: flex; align-items: center; justify-content: space-between; padding: .3rem .45rem .55rem; font-size: .7rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--ml-muted); }
        .ml-tree { display: flex; align-items: center; gap: .5rem; width: 100%; padding: .45rem .55rem; border-radius: .55rem; font-size: .86rem; text-align: left; cursor: pointer; background: transparent; border: 0; color: var(--ml-text); transition: background .12s; }
        .ml-tree:hover { background: var(--ml-inset); }
        .ml-tree.is-active { background: color-mix(in srgb, var(--ml-accent) 13%, transparent); color: var(--ml-accent); font-weight: 600; }
        .ml-tree.is-drop { outline: 2px dashed var(--ml-accent); outline-offset: -2px; background: color-mix(in srgb, var(--ml-accent) 8%, transparent); }
        .ml-tree .n { margin-left: auto; min-width: 1.4rem; text-align: center; font-size: .68rem; font-weight: 600; color: var(--ml-muted); background: var(--ml-inset); border-radius: 999px; padding: .05rem .4rem; }
        .ml-tree.is-active .n { background: color-mix(in srgb, var(--ml-accent) 18%, transparent); color: var(--ml-accent); }
        .ml-ico { width: 1.1rem; height: 1.1rem; flex: none; }
        .ml-main { padding: 1rem; min-height: 24rem; position: relative; }
        .ml-bar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: 1rem; }
        .ml-search { position: relative; flex: 1 1 15rem; min-width: 12rem; }
        .ml-search .ml-ico { position: absolute; left: .65rem; top: 50%; transform: translateY(-50%); color: var(--ml-muted); pointer-events: none; }
        .ml-search input { width: 100%; padding-left: 2.15rem; }
        .ml-input, .ml-select { background: var(--ml-inset); border: 1px solid var(--ml-border); border-radius: .6rem; padding: .5rem .7rem; font-size: .86rem; color: var(--ml-text); height: 2.4rem; }
        .ml-input:focus, .ml-select:focus { border-color: var(--ml-accent); box-shadow: 0 0 0 3px var(--ml-ring); outline: none; }
        .ml-btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; height: 2.4rem; padding: 0 .9rem; border-radius: .6rem; font-size: .84rem; font-weight: 600; border: 1px solid var(--ml-border); background: var(--ml-surface); color: var(--ml-text); cursor: pointer; white-space: nowrap; transition: background .12s, filter .12s; text-decoration: none; }
        .ml-btn:hover { background: var(--ml-inset); }
        .ml-btn:disabled { opacity: .45; cursor: not-allowed; }
        .ml-btn.sm { height: 2rem; padding: 0 .65rem; font-size: .78rem; }
        .ml-btn.icon { width: 2.4rem; padding: 0; }
        .ml-btn.sm.icon { width: 2rem; }
        .ml-btn.primary { background: var(--ml-accent); border-color: var(--ml-accent); color: #fff; }
        .ml-btn.primary:hover { filter: brightness(1.1); background: var(--ml-accent); }
        .ml-btn.danger { color: var(--ml-danger); }
        .ml-btn.danger:hover { background: color-mix(in srgb, var(--ml-danger) 9%, transparent); }
        .ml-btn.danger.solid { background: var(--ml-danger); border-color: var(--ml-danger); color: #fff; }
        .ml-btn.danger.solid:hover { filter: brightness(1.1); background: var(--ml-danger); }
        .ml-seg { display: inline-flex; border: 1px solid var(--ml-border); border-radius: .6rem; overflow: hidden; background: var(--ml-surface); }
        .ml-seg button { display: inline-flex; align-items: center; justify-content: center; width: 2.4rem; height: calc(2.4rem - 2px); border: 0; background: transparent; color: var(--ml-muted); cursor: pointer; }
        .ml-seg button + button { border-left: 1px solid var(--ml-border); }
        .ml-seg button.on { background: color-mix(in srgb, var(--ml-accent) 13%, transparent); color: var(--ml-accent); }
        .ml-crumbs { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; font-size: .88rem; margin-bottom: .9rem; color: var(--ml-muted); min-height: 2rem; }
        .ml-crumbs button.crumb { background: none; border: 0; cursor: pointer; color: var(--ml-accent); padding: .1rem .2rem; border-radius: .3rem; }
        .ml-crumbs button.crumb:hover { text-decoration: underline; }
        .ml-crumbs .acts { margin-left: auto; display: flex; gap: .4rem; flex-wrap: wrap; }
        .ml-folders { display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: .6rem; margin-bottom: 1.1rem; }
        .ml-folder { display: flex; align-items: center; gap: .55rem; padding: .6rem .8rem; border: 1px solid var(--ml-border); border-radius: .7rem; background: var(--ml-surface); font-size: .86rem; font-weight: 500; cursor: pointer; transition: border-color .12s, box-shadow .12s; min-width: 0; }
        .ml-folder:hover { border-color: var(--ml-accent); box-shadow: 0 1px 6px rgba(0,0,0,.07); }
        .ml-folder .ml-ico { color: var(--ml-accent); }
        .ml-folder span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ml-folder.is-drop { outline: 2px dashed var(--ml-accent); background: color-mix(in srgb, var(--ml-accent) 8%, transparent); }
        .ml-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: .85rem; }
        .ml-card { position: relative; border: 1px solid var(--ml-border); border-radius: .8rem; overflow: hidden; background: var(--ml-surface); transition: border-color .12s, box-shadow .12s; }
        .ml-card:hover { border-color: color-mix(in srgb, var(--ml-accent) 55%, var(--ml-border)); box-shadow: 0 3px 12px rgba(0,0,0,.09); }
        .ml-card.is-sel { border-color: var(--ml-accent); box-shadow: 0 0 0 2px var(--ml-accent); }
        .ml-thumb { position: relative; display: flex; align-items: center; justify-content: center; width: 100%; aspect-ratio: 4 / 3; background: var(--ml-inset); border: 0; cursor: pointer; padding: 0; overflow: hidden; }
        .ml-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .ml-thumb .ml-ico { width: 2.6rem; height: 2.6rem; color: var(--ml-muted); }
        .ml-ext { position: absolute; left: .5rem; bottom: .5rem; font-size: .62rem; font-weight: 700; letter-spacing: .05em; padding: .12rem .4rem; border-radius: .3rem; background: rgba(17,24,39,.72); color: #fff; }
        .ml-cap { padding: .55rem .65rem .65rem; }
        .ml-cap .nm { font-size: .82rem; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ml-cap .mt { color: var(--ml-muted); font-size: .72rem; display: flex; gap: .4rem; align-items: center; margin-top: .15rem; min-height: 1.1rem; }
        .ml-check { position: absolute; top: .5rem; left: .5rem; z-index: 2; display: flex; align-items: center; justify-content: center; width: 1.6rem; height: 1.6rem; background: var(--ml-surface); border-radius: .4rem; border: 1px solid var(--ml-border); box-shadow: 0 1px 3px rgba(0,0,0,.15); opacity: 0; transition: opacity .12s; cursor: pointer; }
        .ml-check input { margin: 0; cursor: pointer; width: 1rem; height: 1rem; }
        .ml-card:hover .ml-check, .ml-card.is-sel .ml-check, .ml-grid.has-sel .ml-check, .ml-check:focus-within { opacity: 1; }
        @media (hover: none) { .ml-check { opacity: 1; } }
        .ml-badge { font-size: .62rem; font-weight: 700; padding: .08rem .45rem; border-radius: 999px; background: color-mix(in srgb, var(--ml-accent) 15%, transparent); color: var(--ml-accent); }
        .ml-list { width: 100%; border-collapse: collapse; font-size: .86rem; }
        .ml-list th { text-align: left; font-size: .7rem; text-transform: uppercase; letter-spacing: .06em; color: var(--ml-muted); padding: .45rem .6rem; border-bottom: 1px solid var(--ml-border); }
        .ml-list td { padding: .5rem .6rem; border-bottom: 1px solid var(--ml-border); vertical-align: middle; }
        .ml-list tbody tr:hover td { background: var(--ml-inset); }
        .ml-list tr.is-sel td { background: color-mix(in srgb, var(--ml-accent) 9%, transparent); }
        .ml-list .tn { width: 2.8rem; height: 2.8rem; object-fit: cover; border-radius: .45rem; background: var(--ml-inset); display: block; }
        .ml-sel { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; padding: .55rem .75rem; margin-bottom: 1rem; border-radius: .7rem; background: color-mix(in srgb, var(--ml-accent) 10%, var(--ml-surface)); border: 1px solid color-mix(in srgb, var(--ml-accent) 28%, transparent); font-size: .86rem; position: sticky; top: 4rem; z-index: 5; }
        .ml-sel .sp { flex: 1; }
        .ml-empty { text-align: center; padding: 3.5rem 1rem; color: var(--ml-muted); font-size: .92rem; border: 2px dashed var(--ml-border); border-radius: .9rem; }
        .ml-empty .big { font-weight: 600; color: var(--ml-text); font-size: 1rem; margin-top: .3rem; }
        .ml-drop { position: absolute; inset: 0; z-index: 20; display: flex; align-items: center; justify-content: center; border: 3px dashed var(--ml-accent); border-radius: .9rem; background: color-mix(in srgb, var(--ml-surface) 90%, transparent); font-weight: 700; color: var(--ml-accent); pointer-events: none; }
        .ml-pager { display: flex; gap: .6rem; align-items: center; justify-content: center; margin-top: 1.2rem; font-size: .85rem; color: var(--ml-muted); }
        .ml-backdrop { position: fixed; inset: 0; z-index: 39; background: rgba(15,23,42,.35); }
        .ml-detail { position: fixed; top: 0; right: 0; bottom: 0; width: min(27rem, 100vw); z-index: 40; display: flex; flex-direction: column; background: var(--ml-surface); border-left: 1px solid var(--ml-border); box-shadow: -10px 0 40px rgba(0,0,0,.2); }
        .ml-detail .hd { display: flex; justify-content: space-between; align-items: center; padding: .85rem 1.1rem; border-bottom: 1px solid var(--ml-border); font-size: 1rem; }
        .ml-detail .bd { flex: 1; overflow: auto; padding: 1.1rem; }
        .ml-detail .ft { display: flex; gap: .5rem; flex-wrap: wrap; padding: .85rem 1.1rem; border-top: 1px solid var(--ml-border); background: var(--ml-surface); }
        .ml-detail .pv { display: block; width: 100%; max-height: 17rem; object-fit: contain; background: var(--ml-inset); border: 1px solid var(--ml-border); border-radius: .7rem; }
        .ml-field { display: block; margin-top: .85rem; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--ml-muted); }
        .ml-field input, .ml-field textarea, .ml-field select { display: block; width: 100%; margin-top: .3rem; font-weight: 400; text-transform: none; letter-spacing: 0; font-size: .88rem; background: var(--ml-inset); border: 1px solid var(--ml-border); border-radius: .6rem; padding: .5rem .7rem; height: 2.4rem; color: var(--ml-text); }
        .ml-field input:focus, .ml-field select:focus { border-color: var(--ml-accent); box-shadow: 0 0 0 3px var(--ml-ring); outline: none; background: var(--ml-surface); }
        .ml-field .row { display: flex; gap: .4rem; margin-top: .3rem; }
        .ml-field .row input { margin-top: 0; }
        .ml-help { margin-top: .35rem; font-size: .76rem; font-weight: 400; text-transform: none; letter-spacing: 0; color: var(--ml-muted); }
        .ml-error { margin-top: .3rem; font-size: .76rem; color: var(--ml-danger); }
        .ml-facts { margin-top: 1.1rem; padding: .75rem .85rem; font-size: .82rem; color: var(--ml-muted); display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; background: var(--ml-inset); border-radius: .7rem; }
        .ml-facts b { color: var(--ml-text); font-weight: 600; word-break: break-word; }
        .ml-uploads { position: fixed; left: 1rem; bottom: 1rem; width: min(23rem, calc(100vw - 2rem)); z-index: 50; max-height: 50vh; overflow: auto; box-shadow: 0 10px 30px rgba(0,0,0,.2); }
        .ml-up { padding: .6rem .8rem; border-bottom: 1px solid var(--ml-border); font-size: .8rem; }
        .ml-up .bar { height: .35rem; background: var(--ml-inset); border-radius: 99px; overflow: hidden; margin-top: .35rem; }
        .ml-up .bar i { display: block; height: 100%; background: var(--ml-accent); transition: width .15s; }
        .ml-up.err .bar i { background: var(--ml-danger); }
        .ml-modal { position: fixed; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(15,23,42,.5); }
        .ml-dialog { width: min(26rem, 100%); padding: 1.3rem 1.4rem 1.2rem; border-radius: 1rem; box-shadow: 0 24px 60px rgba(0,0,0,.3); }
        .ml-dialog h3 { margin: 0; font-size: 1.1rem; font-weight: 700; }
        .ml-dialog p { margin: .5rem 0 0; font-size: .9rem; color: var(--ml-muted); line-height: 1.45; }
        .ml-dialog .row { display: flex; gap: .5rem; justify-content: flex-end; margin-top: 1.3rem; }
        .ml-dialog .ic { display: flex; align-items: center; justify-content: center; width: 2.6rem; height: 2.6rem; border-radius: 999px; margin-bottom: .8rem; background: color-mix(in srgb, var(--ml-danger) 12%, transparent); color: var(--ml-danger); }
    </style>

    <script src="{{ asset('admin-media/media-upload.js') }}?v=1" data-navigate-once></script>
    <script>
        window.mediaLibrary = window.mediaLibrary || function (cfg) {
            return {
                uploads: [], seq: 0, running: false,
                dragOver: false, dropTarget: null, copied: false,
                modal: { open: false, title: '', value: '', mode: '', id: null, parent: null, error: '' },
                confirmBox: { open: false, title: '', text: '', label: 'Delete', run: null },

                pick() { this.$refs.picker.click(); },
                onPick(e) { this.enqueue([...e.target.files], this.$wire.folderId); e.target.value = ''; },

                enqueue(files, folderId) {
                    files.forEach((file) => this.uploads.push({
                        id: ++this.seq, name: file.name, size: file.size, file, folderId,
                        pct: 0, state: 'queued', error: '',
                    }));
                    this.run();
                },

                async run() {
                    if (this.running) return;
                    this.running = true;
                    for (const u of this.uploads) {
                        if (u.state === 'queued') {
                            await this.send(u);
                            this.$wire.$refresh();
                        }
                    }
                    this.running = false;
                },

                async send(u) {
                    await OeMediaUploader.upload(u, cfg);
                    if (u.state === 'done') setTimeout(() => { this.uploads = this.uploads.filter((x) => x.id !== u.id); }, 4000);
                },

                dragFiles(e, id) {
                    const sel = [...this.$wire.selected];
                    e.dataTransfer.setData('application/x-media-ids', JSON.stringify(sel.includes(id) ? sel : [id]));
                    e.dataTransfer.effectAllowed = 'move';
                },
                dragFolder(e, id) {
                    e.dataTransfer.setData('application/x-media-folder', String(id));
                    e.dataTransfer.effectAllowed = 'move';
                },
                dropOn(e, folderId) {
                    this.dropTarget = null; this.dragOver = false;
                    const dt = e.dataTransfer;
                    const types = [...dt.types];
                    if (types.includes('application/x-media-ids')) {
                        this.$wire.moveFiles(JSON.parse(dt.getData('application/x-media-ids')), folderId);
                    } else if (types.includes('application/x-media-folder')) {
                        const id = parseInt(dt.getData('application/x-media-folder'), 10);
                        if (id && id !== folderId) this.$wire.moveFolder(id, folderId);
                    } else if (dt.files && dt.files.length) {
                        this.enqueue([...dt.files], folderId);
                    }
                },
                dropMain(e) {
                    const types = [...e.dataTransfer.types];
                    this.dragOver = false;
                    if (types.includes('Files')) this.enqueue([...e.dataTransfer.files], this.$wire.folderId);
                },

                openModal(mode, title, value, id, parent) {
                    this.modal = { open: true, mode, title, value, id, parent, error: '' };
                    this.$nextTick(() => { const i = this.$refs.modalInput; if (i) { i.focus(); i.select(); } });
                },
                submitModal() {
                    const m = this.modal;
                    const name = (m.value || '').trim();
                    if (!name) { this.modal.error = 'Please type a folder name.'; return; }
                    if (m.mode === 'create') this.$wire.createFolder(name, m.parent);
                    else if (m.mode === 'rename') this.$wire.renameFolder(m.id, name);
                    this.modal.open = false;
                },

                escape() {
                    if (this.confirmBox.open) this.confirmBox.open = false;
                    else if (this.modal.open) this.modal.open = false;
                    else if (this.$wire.detailId) this.$wire.closeDetail();
                },

                ask(title, text, label, run) { this.confirmBox = { open: true, title, text, label, run }; },
                confirmRun() { const f = this.confirmBox.run; this.confirmBox.open = false; if (f) f(); },

                copy(text) {
                    if (navigator.clipboard) navigator.clipboard.writeText(text);
                    this.copied = true; setTimeout(() => { this.copied = false; }, 1800);
                },
            };
        };
    </script>

    <div class="ml"
         x-data="mediaLibrary(@js($uploadConfig))"
         x-on:keydown.escape.window="escape()"
         x-on:dragover.window.prevent="if ([...($event.dataTransfer?.types || [])].includes('Files')) dragOver = true"
         x-on:dragleave.window="if (!$event.relatedTarget) dragOver = false"
         x-on:drop.window.prevent="dragOver = false">

        <div class="ml-shell">
            {{-- ─── Folder tree ─────────────────────────────────────── --}}
            <aside class="ml-panel ml-side" aria-label="Folders">
                <div class="ml-side-head">
                    <span>Folders</span>
                    @if($canUpload)
                        <button type="button" class="ml-btn sm icon" title="New top-level folder" aria-label="New top-level folder"
                                x-on:click="openModal('create', 'New folder', '', null, null)">
                            <x-filament::icon icon="heroicon-o-plus" class="ml-ico" />
                        </button>
                    @endif
                </div>

                <button type="button" wire:click="openFolder(null)"
                        class="ml-tree {{ $current === null ? 'is-active' : '' }}">
                    <x-filament::icon icon="heroicon-o-squares-2x2" class="ml-ico" />
                    <span>All media</span><span class="n">{{ $allCount }}</span>
                </button>

                @foreach($tree as $node)
                    <button type="button" wire:key="tree-{{ $node['id'] }}"
                            wire:click="openFolder({{ $node['id'] }})"
                            class="ml-tree {{ $current?->id === $node['id'] ? 'is-active' : '' }}"
                            :class="{ 'is-drop': dropTarget === {{ $node['id'] }} }"
                            style="padding-left: {{ .55 + $node['depth'] * .95 }}rem"
                            @if($canUpload)
                                @unless($node['system']) draggable="true" x-on:dragstart="dragFolder($event, {{ $node['id'] }})" @endunless
                                x-on:dragover.prevent.stop="dropTarget = {{ $node['id'] }}"
                                x-on:dragleave="dropTarget = null"
                                x-on:drop.prevent.stop="dropOn($event, {{ $node['id'] }})"
                            @endif>
                        <x-filament::icon :icon="$current?->id === $node['id'] ? 'heroicon-s-folder-open' : 'heroicon-o-folder'" class="ml-ico" />
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $node['name'] }}</span>
                        <span class="n">{{ $node['count'] }}</span>
                    </button>
                @endforeach
            </aside>

            {{-- ─── Main area ───────────────────────────────────────── --}}
            <section class="ml-panel ml-main"
                     x-on:dragover.prevent="if ([...($event.dataTransfer?.types || [])].includes('Files')) dragOver = true"
                     x-on:drop.prevent.stop="dropMain($event)">

                <div class="ml-drop" x-show="dragOver" x-cloak>Drop files to upload{{ $current ? ' into '.$current->name : '' }}</div>

                <div class="ml-bar">
                    <div class="ml-search">
                        <x-filament::icon icon="heroicon-o-magnifying-glass" class="ml-ico" />
                        <input type="search" class="ml-input" placeholder="Search name, title or alt text…" aria-label="Search files" wire:model.live.debounce.400ms="search">
                    </div>
                    <select class="ml-select" aria-label="File type" wire:model.live="kind">
                        <option value="">All types</option>
                        <option value="image">Images</option>
                        <option value="document">Documents</option>
                        <option value="video">Videos</option>
                        <option value="archive">Archives</option>
                    </select>
                    <select class="ml-select" aria-label="Sort" wire:model.live="sort">
                        <option value="newest">Newest first</option>
                        <option value="oldest">Oldest first</option>
                        <option value="name">Name A–Z</option>
                        <option value="size">Largest first</option>
                    </select>
                    <div class="ml-seg" role="group" aria-label="View">
                        <button type="button" class="{{ $viewMode === 'grid' ? 'on' : '' }}" wire:click="$set('viewMode', 'grid')" title="Grid view" aria-label="Grid view" aria-pressed="{{ $viewMode === 'grid' ? 'true' : 'false' }}">
                            <x-filament::icon icon="heroicon-o-squares-2x2" class="ml-ico" />
                        </button>
                        <button type="button" class="{{ $viewMode === 'list' ? 'on' : '' }}" wire:click="$set('viewMode', 'list')" title="List view" aria-label="List view" aria-pressed="{{ $viewMode === 'list' ? 'true' : 'false' }}">
                            <x-filament::icon icon="heroicon-o-list-bullet" class="ml-ico" />
                        </button>
                    </div>
                    @if($canUpload)
                        <input type="file" multiple class="hidden" style="display:none" x-ref="picker" accept="{{ $accept }}" x-on:change="onPick($event)">
                        <button type="button" class="ml-btn primary" x-on:click="pick()">
                            <x-filament::icon icon="heroicon-o-arrow-up-tray" class="ml-ico" /> Upload
                        </button>
                    @endif
                </div>

                {{-- breadcrumb + folder actions --}}
                <div class="ml-crumbs">
                    <button type="button" class="crumb" wire:click="openFolder(null)">All media</button>
                    @foreach($breadcrumb as $crumb)
                        <span>/</span>
                        @if($loop->last)
                            <strong style="color:var(--ml-text)">{{ $crumb->name }}</strong>
                        @else
                            <button type="button" class="crumb" wire:click="openFolder({{ $crumb->id }})">{{ $crumb->name }}</button>
                        @endif
                    @endforeach

                    @if($current && $canUpload)
                        <span class="acts">
                            <button type="button" class="ml-btn sm" x-on:click="openModal('create', 'New subfolder in {{ addslashes($current->name) }}', '', null, {{ $current->id }})">
                                <x-filament::icon icon="heroicon-o-folder-plus" class="ml-ico" /> New subfolder
                            </button>
                            <button type="button" class="ml-btn sm" x-on:click="openModal('rename', 'Rename folder', @js($current->name), {{ $current->id }}, null)">
                                <x-filament::icon icon="heroicon-o-pencil-square" class="ml-ico" /> Rename
                            </button>
                            @if($canDelete && ! $current->isSystem())
                                <button type="button" class="ml-btn sm danger"
                                        x-on:click="ask('Delete this folder?', 'The folder must be empty. Files are never deleted by this.', 'Delete folder', () => $wire.deleteFolder({{ $current->id }}))">
                                    <x-filament::icon icon="heroicon-o-trash" class="ml-ico" /> Delete
                                </button>
                            @endif
                        </span>
                    @endif
                </div>

                @if($current && $subfolders->isNotEmpty())
                    <div class="ml-folders">
                        @foreach($subfolders as $sub)
                            <div class="ml-folder" wire:key="sub-{{ $sub->id }}" wire:click="openFolder({{ $sub->id }})" role="button" tabindex="0"
                                 x-on:keydown.enter="$wire.openFolder({{ $sub->id }})"
                                 :class="{ 'is-drop': dropTarget === 's{{ $sub->id }}' }"
                                 @if($canUpload)
                                     draggable="true" x-on:dragstart="dragFolder($event, {{ $sub->id }})"
                                     x-on:dragover.prevent.stop="dropTarget = 's{{ $sub->id }}'"
                                     x-on:dragleave="dropTarget = null"
                                     x-on:drop.prevent.stop="dropOn($event, {{ $sub->id }})"
                                 @endif>
                                <x-filament::icon icon="heroicon-o-folder" class="ml-ico" /> <span>{{ $sub->name }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- bulk bar --}}
                @if(count($selected) > 0)
                    <div class="ml-sel">
                        <strong>{{ count($selected) }} selected</strong>
                        <span class="sp"></span>
                        @if($canUpload)
                            <select class="ml-select" aria-label="Move selected files to a folder"
                                    x-on:change="if ($event.target.value) { $wire.moveFiles([...$wire.selected], parseInt($event.target.value, 10)); $event.target.value = '' }">
                                <option value="">Move to…</option>
                                @foreach($tree as $node)
                                    <option value="{{ $node['id'] }}">{{ str_repeat('— ', $node['depth']) }}{{ $node['name'] }}</option>
                                @endforeach
                            </select>
                        @endif
                        @if($canDelete)
                            <button type="button" class="ml-btn danger"
                                    x-on:click="ask('Delete {{ count($selected) }} selected file(s)?', 'This cannot be undone. Files that are still in use are kept.', 'Delete', () => $wire.deleteFiles([...$wire.selected]))">
                                <x-filament::icon icon="heroicon-o-trash" class="ml-ico" /> Delete
                            </button>
                        @endif
                        <button type="button" class="ml-btn" wire:click="clearSelection">Clear</button>
                    </div>
                @endif

                {{-- files --}}
                @if($files->isEmpty())
                    <div class="ml-empty">
                        <x-filament::icon icon="heroicon-o-photo" class="ml-ico" style="width:2.8rem;height:2.8rem;margin:0 auto .4rem;opacity:.6" />
                        @if($search !== '' || $kind !== '')
                            <div class="big">No files match your search</div>
                            <div>Try another word or choose “All types”.</div>
                        @else
                            <div class="big">{{ $current ? 'This folder is empty' : 'No files yet' }}</div>
                            @if($canUpload)<div>Drag files here or press Upload.</div>@endif
                        @endif
                        <div style="margin-top:.6rem;font-size:.76rem">
                            Max size: images {{ $limits['image'] ?? '' }}, documents {{ $limits['document'] ?? '' }}, videos {{ $limits['video'] ?? '' }}.
                        </div>
                    </div>
                @elseif($viewMode === 'grid')
                    <div class="ml-grid {{ count($selected) > 0 ? 'has-sel' : '' }}">
                        @foreach($files as $file)
                            <div class="ml-card {{ in_array($file->id, $selected, true) ? 'is-sel' : '' }}" wire:key="file-{{ $file->id }}"
                                 @if($canUpload) draggable="true" x-on:dragstart="dragFiles($event, {{ $file->id }})" @endif>
                                <label class="ml-check" title="Select">
                                    <input type="checkbox" aria-label="Select {{ $file->file_name }}" wire:click="toggleSelect({{ $file->id }})" @checked(in_array($file->id, $selected, true))>
                                </label>
                                <button type="button" class="ml-thumb" wire:click="openDetail({{ $file->id }})" title="Open details" aria-label="Open details for {{ $file->file_name }}">
                                    @if($file->isImage())
                                        <img src="{{ $file->file_url }}" alt="{{ $file->alt_text }}" loading="lazy">
                                    @else
                                        <x-filament::icon :icon="$kindIcon($file->kind)" class="ml-ico" />
                                        @if($ext($file->file_name))<span class="ml-ext">{{ $ext($file->file_name) }}</span>@endif
                                    @endif
                                </button>
                                <div class="ml-cap">
                                    <div class="nm" title="{{ $file->file_name }}">{{ $file->title ?: $file->file_name }}</div>
                                    <div class="mt">
                                        <span>{{ $human($file->size) }}</span>
                                        @if(in_array($file->id, $usedIds, true)) <span class="ml-badge">In use</span> @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <table class="ml-list">
                        <thead><tr><th style="width:2rem"></th><th style="width:3.6rem"></th><th>Name</th><th>Folder</th><th>Type</th><th>Size</th><th>Uploaded</th></tr></thead>
                        <tbody>
                        @foreach($files as $file)
                            <tr wire:key="row-{{ $file->id }}" class="{{ in_array($file->id, $selected, true) ? 'is-sel' : '' }}"
                                @if($canUpload) draggable="true" x-on:dragstart="dragFiles($event, {{ $file->id }})" @endif>
                                <td><input type="checkbox" aria-label="Select {{ $file->file_name }}" wire:click="toggleSelect({{ $file->id }})" @checked(in_array($file->id, $selected, true))></td>
                                <td>
                                    @if($file->isImage())
                                        <img class="tn" src="{{ $file->file_url }}" alt="" loading="lazy">
                                    @else
                                        <x-filament::icon :icon="$kindIcon($file->kind)" class="ml-ico" style="width:1.8rem;height:1.8rem" />
                                    @endif
                                </td>
                                <td><button type="button" wire:click="openDetail({{ $file->id }})" style="text-align:left;background:none;border:0;cursor:pointer;color:var(--ml-accent);font-weight:600">{{ $file->title ?: $file->file_name }}</button>
                                    @if(in_array($file->id, $usedIds, true)) <span class="ml-badge">In use</span> @endif</td>
                                <td>{{ $file->folder?->name ?? '—' }}</td>
                                <td>{{ $file->kind ?? '—' }}</td>
                                <td>{{ $human($file->size) }}</td>
                                <td>{{ $file->created_at?->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif

                @if($lastPage > 1)
                    <div class="ml-pager">
                        <button type="button" class="ml-btn sm" wire:click="goToPage({{ $page - 1 }})" @disabled($page <= 1)>Previous</button>
                        <span>Page {{ $page }} of {{ $lastPage }} · {{ $total }} files</span>
                        <button type="button" class="ml-btn sm" wire:click="goToPage({{ $page + 1 }})" @disabled($page >= $lastPage)>Next</button>
                    </div>
                @endif
            </section>
        </div>

        {{-- ─── Detail drawer ───────────────────────────────────────── --}}
        @if($detailMedia)
            <div class="ml-backdrop" wire:click="closeDetail" wire:key="detail-bg-{{ $detailMedia->id }}"></div>
            <aside class="ml-detail" wire:key="detail-{{ $detailMedia->id }}" role="dialog" aria-label="File details"
                   >
                <div class="hd">
                    <strong>File details</strong>
                    <button type="button" class="ml-btn sm" wire:click="closeDetail">
                        <x-filament::icon icon="heroicon-o-x-mark" class="ml-ico" /> Close
                    </button>
                </div>

                <div class="bd">
                    @if($detailMedia->isImage())
                        <img class="pv" src="{{ $detailMedia->file_url }}" alt="{{ $detailMedia->alt_text }}">
                    @elseif($detailMedia->kind === 'video')
                        <video class="pv" src="{{ $detailMedia->file_url }}" controls preload="metadata"></video>
                    @else
                        <div class="pv" style="display:flex;align-items:center;justify-content:center;height:9rem">
                            <x-filament::icon :icon="$kindIcon($detailMedia->kind)" class="ml-ico" style="width:3rem;height:3rem;color:var(--ml-muted)" />
                        </div>
                    @endif

                    <label class="ml-field">File name <input type="text" wire:model="detail.file_name"></label>
                    @error('detail.file_name') <div class="ml-error">{{ $message }}</div> @enderror
                    <label class="ml-field">Title <input type="text" wire:model="detail.title"></label>
                    @if($detailMedia->isImage())
                        <label class="ml-field">Alt text <input type="text" wire:model="detail.alt_text" placeholder="Describe the image (SEO and accessibility)">
                            <span class="ml-help">Read by screen readers and search engines. Describe what the picture shows.</span>
                        </label>
                    @endif
                    <label class="ml-field">Caption <input type="text" wire:model="detail.caption"></label>

                    <label class="ml-field">File URL
                        <span class="row">
                            <input type="text" readonly value="{{ $detailMedia->file_url }}" x-on:focus="$event.target.select()">
                            <button type="button" class="ml-btn" style="flex:none" x-on:click="copy(@js($detailMedia->file_url))">
                                <span x-show="!copied">Copy</span><span x-show="copied" x-cloak>Copied ✓</span>
                            </button>
                        </span>
                    </label>

                    @if($canUpload)
                        <label class="ml-field">Folder
                            <select x-on:change="$wire.moveFiles([{{ $detailMedia->id }}], $event.target.value ? parseInt($event.target.value, 10) : null)">
                                @foreach($tree as $node)
                                    <option value="{{ $node['id'] }}" @selected($detailMedia->folder_id === $node['id'])>{{ str_repeat('— ', $node['depth']) }}{{ $node['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                    <div class="ml-facts">
                        <span>Type</span><b>{{ $detailMedia->mime_type }}</b>
                        <span>Size</span><b>{{ $human($detailMedia->size) }}</b>
                        @if($detailMedia->width)<span>Dimensions</span><b>{{ $detailMedia->width }} × {{ $detailMedia->height }} px</b>@endif
                        <span>Uploaded</span><b>{{ $detailMedia->created_at?->format('M j, Y H:i') }}</b>
                        <span>Used in</span>
                        <b>
                            @forelse($detailUsage as $label => $count)
                                {{ $count }} × {{ $label }}@unless($loop->last), @endunless
                            @empty
                                Not used anywhere
                            @endforelse
                        </b>
                    </div>
                </div>

                <div class="ft">
                    @if($canUpload)<button type="button" class="ml-btn primary" wire:click="saveDetail">Save changes</button>@endif
                    <a class="ml-btn" href="{{ $detailMedia->file_url }}" target="_blank" rel="noopener">Open</a>
                    @if($canDelete)
                        <button type="button" class="ml-btn danger" style="margin-left:auto"
                                x-on:click="ask('Delete this file?', 'It will be removed permanently. If it is still used somewhere it is kept and you will see where.', 'Delete', () => $wire.deleteFiles([{{ $detailMedia->id }}]))">Delete</button>
                    @endif
                </div>
            </aside>
        @endif

        {{-- ─── Upload progress ─────────────────────────────────────── --}}
        <div class="ml-panel ml-uploads" x-show="uploads.length" x-cloak>
            <template x-for="u in uploads" :key="u.id">
                <div class="ml-up" :class="{ err: u.state === 'error' }">
                    <div style="display:flex;justify-content:space-between;gap:.5rem">
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap" x-text="u.name"></span>
                        <span x-text="u.state === 'error' ? 'Failed' : (u.state === 'done' ? 'Done' : (u.state === 'queued' ? 'Waiting' : u.pct + '%'))"></span>
                    </div>
                    <div class="bar"><i :style="'width:' + u.pct + '%'"></i></div>
                    <div x-show="u.error" x-text="u.error" style="color:var(--ml-danger);margin-top:.2rem"></div>
                </div>
            </template>
            <div style="padding:.5rem .7rem;text-align:right">
                <button type="button" class="ml-btn sm" x-on:click="uploads = uploads.filter(u => u.state === 'uploading' || u.state === 'queued')">Clear finished</button>
            </div>
        </div>

        {{-- ─── Folder name dialog ──────────────────────────────────── --}}
        <div class="ml-modal" x-show="modal.open" x-cloak x-on:click.self="modal.open = false">
            <form class="ml-panel ml-dialog" role="dialog" aria-modal="true" x-on:submit.prevent="submitModal()">
                <h3 x-text="modal.title"></h3>
                <label class="ml-field" style="margin-top:1rem">Folder name
                    <input type="text" x-ref="modalInput" x-model="modal.value" maxlength="120" placeholder="e.g. Brake pads" autocomplete="off" x-on:input="modal.error = ''">
                </label>
                <div class="ml-error" x-show="modal.error" x-text="modal.error" x-cloak></div>
                <div class="row">
                    <button type="button" class="ml-btn" x-on:click="modal.open = false">Cancel</button>
                    <button type="submit" class="ml-btn primary" x-text="modal.mode === 'rename' ? 'Save' : 'Create folder'"></button>
                </div>
            </form>
        </div>

        {{-- ─── Confirm dialog (replaces the browser's confirm box) ─── --}}
        <div class="ml-modal" style="z-index:70" x-show="confirmBox.open" x-cloak x-on:click.self="confirmBox.open = false">
            <div class="ml-panel ml-dialog" role="alertdialog" aria-modal="true">
                <div class="ic"><x-filament::icon icon="heroicon-o-trash" class="ml-ico" /></div>
                <h3 x-text="confirmBox.title"></h3>
                <p x-text="confirmBox.text"></p>
                <div class="row">
                    <button type="button" class="ml-btn" x-on:click="confirmBox.open = false">Cancel</button>
                    <button type="button" class="ml-btn danger solid" x-on:click="confirmRun()" x-text="confirmBox.label"></button>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
