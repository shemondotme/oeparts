/*
 * Chunked upload client shared by the Media Library page and the Media Picker
 * field. A file is cut into pieces (cfg.chunkSize) and each piece is POSTed to
 * the chunk endpoint; the server assembles and validates the file after the
 * last piece. Each piece is retried up to 3 times on a network/server hiccup;
 * a validation or permission error (403/413/419/422) stops straight away.
 *
 * upload(u, cfg): u = { file, name, size, folderId, pct, state, error }.
 * It mutates u (so an Alpine-reactive list updates live) and resolves with the
 * created media object, or null when the upload failed (u.error is set).
 */
(function () {
    if (window.OeMediaUploader) return;

    var sleep = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };

    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        var s = '';
        for (var i = 0; i < 32; i++) s += Math.floor(Math.random() * 16).toString(16);
        return s;
    }

    function fail(u, message) {
        u.state = 'error';
        u.error = message;
        return null;
    }

    function sendChunk(u, id, index, total, cfg) {
        return new Promise(function (resolve, reject) {
            var fd = new FormData();
            fd.append('upload_id', id);
            fd.append('index', index);
            fd.append('total', total);
            fd.append('filename', u.name);
            if (u.folderId) fd.append('folder_id', u.folderId);
            fd.append('chunk', u.file.slice(index * cfg.chunkSize, (index + 1) * cfg.chunkSize), 'part');

            var xhr = new XMLHttpRequest();
            xhr.open('POST', cfg.url);
            xhr.setRequestHeader('X-CSRF-TOKEN', cfg.csrf);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.upload.onprogress = function (e) {
                if (e.lengthComputable) u.pct = Math.round(((index + e.loaded / e.total) / total) * 100);
            };
            xhr.onload = function () {
                var body = {};
                try { body = JSON.parse(xhr.responseText); } catch (_) {}
                if (xhr.status >= 200 && xhr.status < 300 && body.success) return resolve(body);

                var first = body.errors ? ((Object.values(body.errors)[0] || [])[0]) : null;
                var err = new Error(first || body.message || ('Upload failed (' + xhr.status + ').'));
                err.fatal = [403, 413, 419, 422].indexOf(xhr.status) !== -1;
                if (xhr.status === 419) err.message = 'Your session expired. Reload the page and try again.';
                if (xhr.status === 413) err.message = 'The server refused this piece (too large).';
                reject(err);
            };
            xhr.onerror = function () { reject(new Error('Network error.')); };
            xhr.send(fd);
        });
    }

    async function upload(u, cfg) {
        var ext = (u.name.split('.').pop() || '').toLowerCase();
        var kind = cfg.extKinds[ext];

        if (!kind || (cfg.allowedKinds && cfg.allowedKinds.indexOf(kind) === -1)) {
            return fail(u, 'This file type is not allowed here.');
        }
        if (u.size === 0) return fail(u, 'The file is empty.');
        if (u.size > cfg.limitsBytes[kind]) {
            return fail(u, 'Too large (max ' + cfg.limitsText[kind] + ' for this type).');
        }

        var total = Math.max(1, Math.ceil(u.size / cfg.chunkSize));
        var id = uuid();
        var last = null;
        u.state = 'uploading';

        for (var i = 0; i < total; i++) {
            var attempt = 0;
            for (;;) {
                try {
                    last = await sendChunk(u, id, i, total, cfg);
                    break;
                } catch (e) {
                    if (e.fatal || ++attempt >= 3) return fail(u, e.message || 'Upload failed.');
                    await sleep(1000 * attempt);
                }
            }
        }

        u.state = 'done';
        u.pct = 100;
        return last && last.file ? last.file : null;
    }

    window.OeMediaUploader = { upload: upload };
})();
