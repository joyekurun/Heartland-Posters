(function () {
  'use strict';

  /* ---------- review forms ---------- */
  document.querySelectorAll('[data-review]').forEach(function (form) {
    var card = form.closest('.card');
    var id = card.dataset.id;
    var chosen = '';
    var buttons = form.querySelectorAll('[data-set]');
    var saved = form.querySelector('[data-saved]');

    buttons.forEach(function (b) {
      b.addEventListener('click', function () {
        chosen = b.dataset.set;
        buttons.forEach(function (x) {
          var on = x === b;
          x.classList.toggle('is-on', on);
          x.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        form.querySelector('textarea').focus();
        markPending();
      });
    });
    form.querySelector('textarea').addEventListener('input', markPending);

    // Shows that a choice or comment is waiting to be saved, and lights up Save.
    function markPending() {
      var waiting = chosen || form.querySelector('textarea').value.trim();
      form.classList.toggle('is-pending', !!waiting);
      show(waiting ? 'Not saved yet. Press Save.' : '', false);
    }

    form.addEventListener('submit', function (e) { e.preventDefault(); send(); });

    function send() {
      var comment = form.querySelector('textarea').value.trim();
      if (!chosen && !comment) { show('Choose Approve or Needs changes, or write a comment.', true); return; }
      var fd = new FormData();
      fd.append('csrf', window.REVIEW.csrf);
      fd.append('id', id);
      fd.append('status', chosen);
      fd.append('comment', comment);
      show('Saving…');
      fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          if (!res.ok || !res.j.ok) { show(res.j.error || 'Could not save. Please try again.', true); return; }
          var st = card.querySelector('[data-status]');
          st.textContent = res.j.statusLabel;
          st.className = 'status status-' + (res.j.status || 'none');
          var dot = document.querySelector('[data-nav="' + id + '"] .dot');
          if (dot) dot.className = 'dot dot-' + (res.j.status || 'none');
          var count = document.getElementById('reviewedCount');
          if (count) count.textContent = res.j.reviewed;
          document.querySelectorAll('[data-finish]').forEach(function (f) {
            f.classList.toggle('is-complete', res.j.reviewed >= (parseInt(f.dataset.total, 10) || 0));
          });
          var list = card.querySelector('[data-comments]');
          list.innerHTML = '';
          res.j.comments.forEach(function (c) {
            var li = document.createElement('li');
            var s = document.createElement('span');
            s.textContent = c.when;
            li.appendChild(s);
            li.appendChild(document.createTextNode(c.text));
            list.appendChild(li);
          });
          form.querySelector('textarea').value = '';
          chosen = '';
          form.classList.remove('is-pending');
          buttons.forEach(function (x) {
            var on = x.dataset.set === res.j.status;
            x.classList.toggle('is-on', on);
            x.setAttribute('aria-pressed', on ? 'true' : 'false');
          });
          show('Saved.');
        })
        .catch(function () { show('No connection. Please try again.', true); });
    }
    function show(msg, err) { saved.textContent = msg; saved.classList.toggle('is-error', !!err); }
  });

  /* ---------- "I'm done": one summary email ---------- */
  document.querySelectorAll('[data-finish-btn]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var total = parseInt(btn.closest('[data-finish]').dataset.total, 10) || 0;
      var done = parseInt((document.getElementById('reviewedCount') || {}).textContent, 10) || 0;
      if (document.querySelector('form.is-pending') &&
          !window.confirm('Some posters have a choice or comment that has not been saved yet. Send your review without them?')) return;
      if (done < total &&
          !window.confirm('You have reviewed ' + done + ' of ' + total + ' posters. Send your review now?')) return;
      var fd = new FormData();
      fd.append('csrf', window.REVIEW.csrf);
      fd.append('action', 'finish');
      document.querySelectorAll('[data-finish-btn]').forEach(function (b) { b.disabled = true; });
      fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var msg = j.ok ? 'Thank you! Your review was sent ' + j.when + '. You can still make changes and send again.'
                         : (j.error || 'Could not send. Please try again.');
          document.querySelectorAll('[data-finish-note]').forEach(function (n) { n.textContent = msg; n.classList.toggle('is-error', !j.ok); });
        })
        .catch(function () {
          document.querySelectorAll('[data-finish-note]').forEach(function (n) { n.textContent = 'No connection. Please try again.'; n.classList.add('is-error'); });
        })
        .finally(function () { document.querySelectorAll('[data-finish-btn]').forEach(function (b) { b.disabled = false; }); });
    });
  });

  window.addEventListener('beforeunload', function (e) {
    if (document.querySelector('form.is-pending')) { e.preventDefault(); e.returnValue = ''; }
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
