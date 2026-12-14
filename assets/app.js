(function () {
  'use strict';

  var dock = document.querySelector('[data-dock]');
  var total = dock ? parseInt(dock.dataset.total, 10) || 0 : 0;

  function post(fields) {
    var fd = new FormData();
    fd.append('csrf', window.REVIEW.csrf);
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    return fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error(j.error || 'Could not save. Please try again.'); return j; }); });
  }

  /* ---------- the floating progress bar ---------- */
  function updateDock(j) {
    document.querySelectorAll('[data-reviewed]').forEach(function (n) { n.textContent = j.reviewed; });
    var a = document.querySelector('[data-n-approved]'), c = document.querySelector('[data-n-changes]');
    if (a) a.textContent = j.approved;
    if (c) c.textContent = j.changes;
    var bar = document.querySelector('[data-bar]');
    if (bar) bar.style.width = (total ? Math.round(j.reviewed / total * 100) : 0) + '%';
    var complete = total > 0 && j.reviewed >= total;
    dock.classList.toggle('is-complete', complete);
    document.querySelector('[data-step2]').classList.toggle('is-done', complete);
    document.querySelector('[data-send-review]').disabled = !complete;
    var note = document.querySelector('[data-dock-note]');
    if (!note.dataset.sent) note.textContent = complete ? 'All done. Ready to send.' : 'Turns green when every poster is reviewed.';
    else if (complete) note.textContent = 'You made changes. Send again to update.';
  }

  /* ---------- each poster: Approve, or Needs changes + comment ---------- */
  document.querySelectorAll('[data-review]').forEach(function (box) {
    var card = box.closest('.card');
    var id = card.dataset.id;
    var approveBtn = box.querySelector('[data-approve]');
    var changesBtn = box.querySelector('[data-changes]');
    var form = box.querySelector('[data-change-form]');
    var textarea = form.querySelector('textarea');
    var saved = box.querySelector('[data-saved]');

    function show(msg, err) { saved.textContent = msg; saved.classList.toggle('is-error', !!err); }
    function setStatus(st) {
      box.dataset.status = st;
      approveBtn.classList.toggle('is-on', st === 'approved');
      approveBtn.setAttribute('aria-pressed', st === 'approved' ? 'true' : 'false');
      approveBtn.querySelector('[data-label]').textContent = st === 'approved' ? 'Approved' : 'Approve';
      changesBtn.classList.toggle('is-on', st === 'changes');
      changesBtn.setAttribute('aria-pressed', st === 'changes' ? 'true' : 'false');
      var dot = document.querySelector('[data-nav="' + id + '"] .dot');
      if (dot) dot.className = 'dot dot-' + (st || 'none');
    }
    // While the comment box is open, Approve shows its plain default look.
    // Closing the box without saving puts back whatever is actually saved.
    function openBox(open) {
      form.hidden = !open;
      changesBtn.classList.toggle('is-open', open);
      changesBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      // While writing, Save is the only action: Approve is dimmed and can't be tapped.
      approveBtn.disabled = open;
      box.classList.toggle('is-writing', open);
      if (open) {
        approveBtn.classList.remove('is-on');
        approveBtn.setAttribute('aria-pressed', 'false');
        approveBtn.querySelector('[data-label]').textContent = 'Approve';
        textarea.focus();
      } else {
        setStatus(box.dataset.status || '');
      }
    }
    function renderComments(list) {
      var ul = box.querySelector('[data-comments]');
      ul.innerHTML = '';
      list.forEach(function (c) {
        var li = document.createElement('li'), s = document.createElement('span');
        s.textContent = c.when; li.appendChild(s); li.appendChild(document.createTextNode(c.text)); ul.appendChild(li);
      });
    }

    approveBtn.addEventListener('click', function () {
      // A comment typed but not yet saved is never thrown away:
      // it is saved together with the approval.
      var draft = form.hidden ? '' : textarea.value.trim();
      if (box.dataset.status === 'approved' && !draft) { openBox(false); return; }
      var before = box.dataset.status;
      approveBtn.disabled = true;
      show('Saving…');
      post({ id: id, status: 'approved', comment: draft })
        .then(function (j) {
          textarea.value = '';
          setStatus('approved');           // green with the tick
          openBox(false);
          show(draft ? 'Approved, and your comment was saved.' : 'Approved and saved.');
          renderComments(j.comments); updateDock(j);
        })
        .catch(function (e) { setStatus(before); show(e.message, true); })
        .finally(function () { approveBtn.disabled = !form.hidden; });
    });

    changesBtn.addEventListener('click', function () {
      if (!form.hidden && textarea.value.trim()) { textarea.focus(); return; }   // never close over typed text
      openBox(form.hidden); show('');
    });
    form.querySelector('[data-cancel]').addEventListener('click', function () { textarea.value = ''; openBox(false); show(''); });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var text = textarea.value.trim();
      if (!text) { show('Please write what you would like changed.', true); textarea.focus(); return; }
      show('Saving…');
      post({ id: id, status: 'changes', comment: text })
        .then(function (j) {
          textarea.value = ''; setStatus('changes'); openBox(false);
          show('Saved. Thank you.'); renderComments(j.comments); updateDock(j);
        })
        .catch(function (err) { show(err.message, true); });
    });
  });

  /* ---------- Send my review (only when every poster is reviewed) ---------- */
  var sendBtn = document.querySelector('[data-send-review]');
  if (sendBtn) sendBtn.addEventListener('click', function () {
    if (sendBtn.disabled) return;
    var note = document.querySelector('[data-dock-note]');
    sendBtn.disabled = true; note.textContent = 'Sending…';
    post({ action: 'finish' })
      .then(function (j) {
        note.dataset.sent = '1';
        note.textContent = 'Sent ' + j.when + '. Thank you!';
        document.querySelector('[data-step3]').classList.add('is-done');
        dock.classList.add('is-sent');
      })
      .catch(function (e) { note.textContent = e.message; })
      .finally(function () { sendBtn.disabled = !(total > 0 && dock.classList.contains('is-complete')); });
  });

  window.addEventListener('beforeunload', function (e) {
    var open = Array.prototype.some.call(document.querySelectorAll('[data-change-form]'), function (f) { return !f.hidden && f.querySelector('textarea').value.trim(); });
    if (open) { e.preventDefault(); e.returnValue = ''; }
  });

  /* ---------- sidebar: highlight the poster in view ---------- */
  var navLinks = {};
  document.querySelectorAll('[data-nav]').forEach(function (a) { navLinks[a.dataset.nav] = a; });
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        Object.keys(navLinks).forEach(function (k) { navLinks[k].classList.remove('is-active'); });
        var a = navLinks[en.target.dataset.id];
        if (a) a.classList.add('is-active');
      });
    }, { rootMargin: '-40% 0px -55% 0px' });
    document.querySelectorAll('.card').forEach(function (c) { io.observe(c); });
  }

  /* ---------- zoom viewer ---------- */
  var viewer = document.getElementById('viewer');
  if (!viewer) return;
  var stage = document.getElementById('stage');
  var img = document.getElementById('viewerImg');
  var title = document.getElementById('viewerTitle');
  var fullLink = document.getElementById('fullLink');
  var frames = Array.prototype.slice.call(document.querySelectorAll('.frame[data-zoom]'));
  var index = -1, lastFocus = null;
  var scale = 1, minScale = 1, tx = 0, ty = 0, natW = 0, natH = 0;
  var pointers = new Map(), startDist = 0, startScale = 1, startMid = null, dragStart = null, lastTap = 0;

  function apply() { img.style.transform = 'translate(' + tx + 'px,' + ty + 'px) scale(' + scale + ')'; }
  function clamp() {
    var sw = stage.clientWidth, sh = stage.clientHeight, w = natW * scale, h = natH * scale;
    tx = w <= sw ? (sw - w) / 2 : Math.min(0, Math.max(sw - w, tx));
    ty = h <= sh ? (sh - h) / 2 : Math.min(0, Math.max(sh - h, ty));
  }
  function fit() {
    if (!natW) return;
    minScale = Math.min(stage.clientWidth / natW, stage.clientHeight / natH);
    scale = minScale; tx = 0; ty = 0; clamp(); apply();
  }
  function zoomAt(newScale, cx, cy) {
    newScale = Math.max(minScale, Math.min(newScale, Math.max(minScale * 8, 1.5)));
    tx = cx - (cx - tx) * (newScale / scale);
    ty = cy - (cy - ty) * (newScale / scale);
    scale = newScale; clamp(); apply();
  }
  function centre() { return { x: stage.clientWidth / 2, y: stage.clientHeight / 2 }; }

  function open(i) {
    index = (i + frames.length) % frames.length;
    var f = frames[index];
    var card = f.closest('.card');
    title.textContent = 'No. ' + card.dataset.id + ' · ' + card.querySelector('h2').textContent;
    fullLink.href = f.dataset.zoom;
    natW = 0;
    img.onload = null;
    img.src = f.dataset.thumb;               // quick preview first
    img.alt = card.querySelector('h2').textContent;
    img.onload = function () { natW = img.naturalWidth; natH = img.naturalHeight; img.style.width = natW + 'px'; fit(); };
    var full = new Image();                  // then swap in the sharp file
    full.onload = function () {
      if (frames[index] !== f) return;
      var rel = natW ? { s: scale / minScale, x: tx, y: ty } : null;
      img.onload = function () {
        natW = img.naturalWidth; natH = img.naturalHeight; img.style.width = natW + 'px';
        var keep = rel && rel.s > 1.01;
        fit();
        if (keep) { var c = centre(); zoomAt(minScale * rel.s, c.x, c.y); }
      };
      img.src = full.src;
    };
    full.src = f.dataset.zoom;
    if (viewer.hidden) {
      lastFocus = document.activeElement;
      viewer.hidden = false;
      document.body.style.overflow = 'hidden';
      viewer.querySelector('.viewer-close').focus();
    }
  }
  function close() {
    viewer.hidden = true;
    document.body.style.overflow = '';
    img.removeAttribute('src');
    if (lastFocus) lastFocus.focus();
  }

  frames.forEach(function (f, i) { f.addEventListener('click', function () { open(i); }); });
  viewer.addEventListener('click', function (e) {
    var b = e.target.closest('[data-v]'); if (!b) return;
    var c = centre();
    switch (b.dataset.v) {
      case 'close': close(); break;
      case 'prev': open(index - 1); break;
      case 'next': open(index + 1); break;
      case 'in': zoomAt(scale * 1.6, c.x, c.y); break;
      case 'out': zoomAt(scale / 1.6, c.x, c.y); break;
      case 'reset': fit(); break;
    }
  });
  document.addEventListener('keydown', function (e) {
    if (viewer.hidden) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowRight') open(index + 1);
    else if (e.key === 'ArrowLeft') open(index - 1);
    else if (e.key === '+' || e.key === '=') { var c = centre(); zoomAt(scale * 1.4, c.x, c.y); }
    else if (e.key === '-') { var d = centre(); zoomAt(scale / 1.4, d.x, d.y); }
    else if (e.key === 'Tab') {               // keep focus inside the viewer
      var items = viewer.querySelectorAll('button,a[href]');
      var first = items[0], last = items[items.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
  window.addEventListener('resize', function () { if (!viewer.hidden) fit(); });

  stage.addEventListener('wheel', function (e) {
    e.preventDefault();
    var r = stage.getBoundingClientRect();
    zoomAt(scale * Math.exp(-e.deltaY * 0.0015), e.clientX - r.left, e.clientY - r.top);
  }, { passive: false });

  function local(e) { var r = stage.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
  stage.addEventListener('pointerdown', function (e) {
    stage.setPointerCapture(e.pointerId);
    pointers.set(e.pointerId, local(e));
    if (pointers.size === 1) {
      var now = Date.now(), p = local(e);
      if (now - lastTap < 300) {               // double tap / double click
        if (scale > minScale * 1.05) fit(); else zoomAt(minScale * 3, p.x, p.y);
        lastTap = 0; return;
      }
      lastTap = now;
      dragStart = { x: p.x - tx, y: p.y - ty };
      stage.classList.add('is-dragging');
    } else if (pointers.size === 2) {
      var pts = Array.from(pointers.values());
      startDist = Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y);
      startScale = scale;
      startMid = { x: (pts[0].x + pts[1].x) / 2, y: (pts[0].y + pts[1].y) / 2 };
      dragStart = null;
    }
  });
  stage.addEventListener('pointermove', function (e) {
    if (!pointers.has(e.pointerId)) return;
    pointers.set(e.pointerId, local(e));
    if (pointers.size === 2 && startDist) {
      var pts = Array.from(pointers.values());
      var dist = Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y);
      var mid = { x: (pts[0].x + pts[1].x) / 2, y: (pts[0].y + pts[1].y) / 2 };
      tx += mid.x - startMid.x; ty += mid.y - startMid.y; startMid = mid;
      zoomAt(startScale * dist / startDist, mid.x, mid.y);
    } else if (pointers.size === 1 && dragStart) {
      var p = local(e);
      tx = p.x - dragStart.x; ty = p.y - dragStart.y; clamp(); apply();
    }
  });
  function up(e) {
    pointers.delete(e.pointerId);
    if (pointers.size < 2) startDist = 0;
    if (pointers.size === 1) { var p = Array.from(pointers.values())[0]; dragStart = { x: p.x - tx, y: p.y - ty }; }
    if (pointers.size === 0) { dragStart = null; stage.classList.remove('is-dragging'); }
  }
  stage.addEventListener('pointerup', up);
  stage.addEventListener('pointercancel', up);
})();
