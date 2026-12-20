/* Package Manager Enhancements 1.1.0 - uploading several packages. No automated installation. */
(function () {
  'use strict';
  var tr = window.bspm.tr, fmt = window.bspm.fmt, make = window.bspm.make, presentNotice = window.bspm.notice;
  function enhanceUploads() {
    var input = document.querySelector('form[action*="area=packages"][action*="sa=upload"] input[type="file"][name="package"]');
    if (!input || !window.FormData || !window.XMLHttpRequest || !window.File) return;
    var form = input.form;
    if (!form || form.dataset.bspmEnhanced === 'yes') return;
    // Do not alter SMF's native form or its session token. Keep it as a
    // genuinely independent, discoverable fallback in an expandable section.
    var host = make('section', 'bspm-upload');
    var title = make('h4', 'bspm-upload-title', tr('upload_title'));
    var explanation = make('p', '', tr('upload_desc'));
    var zone = make('div', 'bspm-dropzone');
    zone.setAttribute('role', 'button');
    zone.setAttribute('tabindex', '0');
    zone.setAttribute('aria-label', tr('drop_aria'));
    zone.appendChild(make('strong', '', tr('drop_title')));
    zone.appendChild(make('p', '', tr('drop_desc')));
    var row = make('div', 'bspm-upload-controls');
    var label = make('label', '', tr('choose_files'));
    var queueInput = make('input', 'bspm-queue-input');
    queueInput.type = 'file';
    queueInput.multiple = true;
    queueInput.accept = '.zip,.tgz,.tar.gz';
    queueInput.id = 'bspm-files';
    label.htmlFor = queueInput.id;
    var upload = make('button', 'button bspm-upload-primary', tr('upload_selected'));
    upload.type = 'button';
    upload.disabled = true;
    row.appendChild(label);
    row.appendChild(queueInput);
    row.appendChild(upload);
    var queue = make('ul', 'bspm-queue');
    queue.setAttribute('aria-label', tr('queue_aria'));
    var live = make('div', 'bspm-native-help');
    live.setAttribute('role', 'status');
    live.setAttribute('aria-live', 'polite');
    live.textContent = tr('no_selected');
    var fallback = make('details', 'bspm-fallback');
    var summary = make('summary', '', tr('original_uploader'));
    fallback.appendChild(summary);
    host.appendChild(title);
    host.appendChild(explanation);
    host.appendChild(zone);
    host.appendChild(row);
    host.appendChild(queue);
    host.appendChild(live);
    host.appendChild(fallback);
    form.parentNode.insertBefore(host, form);
    fallback.appendChild(form);
    form.dataset.bspmEnhanced = 'yes';
    var jobs = [], running = false, paused = false;
    function valid(file) { return /\.(zip|tgz|tar\.gz)$/i.test(file.name) && file.size > 0; }
    function renderJob(job) {
      var li = make('li');
      var name = make('span', 'bspm-filename', fmt('file_size', job.file.name, Math.ceil(job.file.size / 1024)));
      var progress = make('progress');
      progress.max = 100;
      progress.value = 0;
      progress.setAttribute('aria-label', fmt('progress', job.file.name));
      var status = make('span', '', tr('ready'));
      var remove = make('button', 'button', tr('remove'));
      remove.type = 'button';
      remove.addEventListener('click', function () {
        if (job.state !== 'queued' && job.state !== 'failed') return;
        var index = jobs.indexOf(job);
        if (index >= 0) jobs.splice(index, 1);
        li.remove();
        refresh();
      });
      li.appendChild(name);
      li.appendChild(progress);
      li.appendChild(status);
      li.appendChild(remove);
      queue.appendChild(li);
      job.progress = progress; job.status = status; job.li = li; job.remove = remove;
    }
    function refresh(message) {
      var pending = jobs.filter(function (j) { return j.state === 'queued'; }).length;
      var done = jobs.filter(function (j) { return j.state === 'done'; }).length;
      upload.disabled = running || pending === 0;
      upload.textContent = tr(paused && pending ? 'resume' : 'upload_selected');
      if (message) live.textContent = message;
      else if (paused && pending) live.textContent = tr('paused');
      else live.textContent = !jobs.length ? tr('no_selected') : fmt('queue_counts', pending, done);
    }
    function addFiles(files) {
      var rejected = [];
      Array.prototype.forEach.call(files, function (file) {
        if (!valid(file)) { rejected.push(file.name); return; }
        if (jobs.some(function (j) { return j.file.name === file.name && j.file.size === file.size && j.state !== 'failed'; })) return;
        var job = {file: file, state: 'queued'};
        jobs.push(job);
        renderJob(job);
      });
      refresh(rejected.length ? fmt('unsupported', rejected.join(', ')) : null);
    }
    queueInput.addEventListener('change', function () { addFiles(queueInput.files); queueInput.value = ''; });
    var dragDepth = 0;
    zone.addEventListener('dragenter', function (ev) { ev.preventDefault(); dragDepth++; zone.classList.add('bspm-dragging'); });
    zone.addEventListener('dragover', function (ev) { ev.preventDefault(); });
    zone.addEventListener('dragleave', function (ev) { ev.preventDefault(); dragDepth = Math.max(0, dragDepth - 1); if (!dragDepth) zone.classList.remove('bspm-dragging'); });
    zone.addEventListener('drop', function (ev) { ev.preventDefault(); dragDepth = 0; zone.classList.remove('bspm-dragging'); });
    zone.addEventListener('drop', function (ev) { if (ev.dataTransfer && ev.dataTransfer.files) addFiles(ev.dataTransfer.files); });
    zone.addEventListener('click', function () { queueInput.click(); });
    zone.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); queueInput.click(); }
    });
    // SMF's normal upload endpoint accepts only one $_FILES['package'] per request.
    // Upload sequentially, but never install or execute a package automatically.
    function next() {
      var job = jobs.find(function (j) { return j.state === 'queued'; });
      if (!job) { running = false; refresh(); return; }
      job.state = 'uploading';
      job.status.textContent = tr('uploading');
      job.remove.disabled = true;
      refresh(fmt('uploading_file', job.file.name));
      var data = new FormData(form);
      data.set('package', job.file, job.file.name);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.action, true);
      xhr.upload.addEventListener('progress', function (ev) {
        if (ev.lengthComputable) job.progress.value = Math.min(100, Math.round(ev.loaded * 100 / ev.total));
      });
      function fail(reason) {
        job.state = 'failed';
        job.status.textContent = tr('unconfirmed');
        job.status.className = 'bspm-error';
        job.remove.disabled = false;
        running = false; paused = true;
        refresh(fmt('pause_notice', reason));
      }
      xhr.addEventListener('load', function () {
        // SMF sends its error pages with an error status, so look for its reason first.
        var doc = new DOMParser().parseFromString(xhr.responseText, 'text/html');
        var err = doc.querySelector('.errorbox, #fatal_error .windowbg, #fatal_error, #error_box');
        if (err) { fail((err.textContent.trim() || tr('rejected')).replace(/\s+/g, ' ').slice(0, 250)); return; }
        if (xhr.status < 200 || xhr.status >= 300) { fail(fmt('http_error', xhr.status)); return; }
        var anchor = doc.querySelector('a[href*="area=packages"][href*="sa=install"][href*="package="]');
        if (!anchor) { fail(tr('unconfirmed_file')); return; }
        var destination = new URL(anchor.href, window.location.href);
        if (destination.origin !== window.location.origin) { fail(tr('unexpected_link')); return; }
        job.state = 'done';
        job.progress.value = 100;
        job.status.textContent = tr('uploaded_state');
        var link = make('a', '', tr('review_install'));
        link.href = destination.href;
        job.li.appendChild(link);
        next();
      });
      xhr.addEventListener('error', function () { fail(tr('network_error')); });
      xhr.addEventListener('abort', function () { fail(tr('interrupted')); });
      try { xhr.send(data); } catch (e) { fail(tr('send_error')); }
    }
    upload.addEventListener('click', function () { if (running) return; paused = false; running = true; next(); });
    presentNotice(tr('upload_notice'), host);
  }
  function run() { enhanceUploads(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
}());
