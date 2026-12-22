
// ============PDF loading: Range first, full download as a fallback===========
// With HTTP Range requests pdf.js downloads only what the pages on screen
// need, so a 100+ MB scanned book shows its first pages after a few MB
// instead of after the whole file. 64 KB chunks: when pdf.js opens a
// document it checks the last page, which on an unlinearized scan means
// reading every page's dictionary, each one megabytes apart in the file —
// with 512 KB chunks that check alone pulled tens of MB. Callers fall back to
// `full` (one plain download, the pre-1.5.9 behaviour) when a host mangles
// partial responses (the 1.5.3 "Bad end offset" case) and the open fails.
window.pdfevPdfParams = function (url, full) {
  return full
    ? { url: url, disableRange: true, disableStream: true }
    : { url: url, disableRange: false, disableAutoFetch: true, disableStream: true, rangeChunkSize: 65536 };
};

// ============Bookmarks that point at a page number===========
// A PDF destination normally names its page by reference ([12 0 R /XYZ ...]),
// but some generators (wkhtmltopdf's "__WKANCHOR_*" names, among others)
// write the page index instead ([3 /XYZ ...]). pdf.js's own viewer accepts
// both, but PDFDocumentProxy.getPageIndex() only takes a reference, so
// 3dflipbook's contents panel and in-page links threw "Invalid pageIndex
// request" and the click did nothing. pdf.js doesn't expose the class (and
// its getDocument export is read-only), so the prototype is patched from the
// first document the flipbook opens (see `ready` in startFlipbook()).
window.pdfevPatchPdfDoc = function (doc) {
  var proto = doc && Object.getPrototypeOf(doc);
  if (!proto || proto.__pdfevPageIndex || typeof proto.getPageIndex !== 'function') {
    return;
  }
  var getPageIndex = proto.getPageIndex;
  proto.getPageIndex = function (ref) {
    if (typeof ref === 'number' && ref >= 0 && ref % 1 === 0 && ref < this.numPages) {
      return Promise.resolve(ref);
    }
    return getPageIndex.apply(this, arguments);
  };
  proto.__pdfevPageIndex = true;
};

// ============custom data tabs===========
// Scoped per .archive-newsletter-style block so several newsletter archives
// (e.g. one per category) can sit on the same page independently.
jQuery(document).ready(function ($) {
  $('.archive-newsletter-style').each(function () {
    var $box = $(this);
    $box.find('[data-tab-target]').removeClass('active').first().addClass('active');
    $box.find('[data-tab-content]').removeClass('active').first().addClass('active');
  });
  $(document).on('click', '.archive-newsletter-style [data-tab-target]', function () {
    var $box = $(this).closest('.archive-newsletter-style');
    $box.find('[data-tab-content]').removeClass('active');
    $box.find('[data-tab-target]').removeClass('active');
    $(this).addClass('active');
    $box.find($(this).data('tab-target')).addClass('active');
  });
});


(function($) {
  // Same short form as PDFEV_Functions::compact_count(): 999, 1.2K, 1.2M.
  function pdfevCompactCount(n) {
    n = Math.max(0, parseInt(n, 10) || 0);
    if (n < 1000) return n.toLocaleString('en-US');
    var units = [[1e9, 'B'], [1e6, 'M'], [1e3, 'K']];
    for (var i = 0; i < units.length; i++) {
      if (n >= units[i][0]) {
        var v = Math.floor(n / units[i][0] * 10) / 10;
        if (v >= 100) v = Math.floor(v);
        return v.toLocaleString('en-US', { maximumFractionDigits: 1 }) + units[i][1];
      }
    }
    return String(n);
  }

  // ============Downloads===========
  // Counts one download of a PDF and updates every Download button counter on
  // the page for it. A plain download is already under way (the link itself);
  // with a protected PDF (Pro "Hide File URL") there is no static link, so this
  // call mints one and the browser goes there.
  window.pdfevCountDownload = function (postId, isProtected) {
    var $buttons = $('.download-btn').filter(function () {
      return String($(this).data('post-id')) === String(postId);
    });
    jQuery.ajax({
      url: pdfevFronend.ajaxurl,
      type: 'POST',
      data: {
        action: 'pdfev_count_manager_download',
        ajaxnonce: pdfevFronend.ajaxnonce,
        post_id: postId,
      },
      success: function (response) {
        if (response.success) {
          var count = parseInt(response.data.download_count, 10) || 0;
          $buttons.find('.pdfev-download-counter').text(pdfevCompactCount(count))
            .closest('.pdfev-count').attr('title', count.toLocaleString('en-US'));
          if (isProtected && response.data.download_url) {
            window.location.href = response.data.download_url;
          }
        } else {
          $buttons.find('.pdfev-download-counter').html('Error: ' + response.data.download_count);
        }
      },
      error: function (xhr, status, error) {
        console.log('Error:', error);
      }
    });
  };

  // The viewer toolbar's Download button (shown when an add-on switches it on
  // and the document offers downloads: data-pdfev-download, set by
  // viewer_download_attrs() in PHP). Same path as the page's Download button:
  // the direct link with its file name, or the protected one minted on click,
  // and the download counted either way.
  window.pdfevToolbarDownload = function ($viewer) {
    var link = $viewer.attr('data-pdfev-download');
    if (!link) {
      return;
    }
    var isProtected = link === 'protected';
    if (!isProtected) {
      var a = document.createElement('a');
      a.href = link;
      a.setAttribute('download', $viewer.attr('data-pdfev-download-name') || '');
      document.body.appendChild(a);
      a.click();
      a.parentNode.removeChild(a);
    }
    pdfevCountDownload($viewer.data('id'), isProtected);
  };

  // This is the click event for the download button counter. In Pro "Hide File
  // URL" mode, the button has no real href (data-protected="yes") — the actual
  // download link is minted fresh by this same AJAX call and only then
  // navigated to, instead of being a static link sitting in the page.
  $(document).on('click','.download-btn',function(e){
    var $button = $(this);
    var isProtected = $button.attr('data-protected') === 'yes';

    if (isProtected) {
      e.preventDefault();
    }

    pdfevCountDownload($button.data('post-id'), isProtected);
  });
  // enable 3D flipbook===========
  $('.pdfev-show-flipbook').on('click', function (e) {
    e.preventDefault();

    var $parent = $(this).closest('.pdfev-display-switcher');
    
    $(this).addClass('active');
    $parent.find('.pdfev-show-traditional').removeClass('active');
    
    $parent.find('.pdfev-3dbook-container').show();
    $parent.find('.pdfev-traditional-container').hide();
    initializeFlipbook($parent);
  });

  $('.pdfev-show-traditional').on('click', function (e) {
    e.preventDefault();
    var $parent = $(this).closest('.pdfev-display-switcher');
    $(this).addClass('active');
    $parent.find('.pdfev-show-flipbook').removeClass('active');
    
    $parent.find('.pdfev-traditional-container').show();
    $parent.find('.pdfev-3dbook-container').hide();
    initScrollReaders();
  });

  // ===initialize the flipbook===
  $(document).ready(function(){
    initializeFlipbook();
    initializeProtectedIframes();
    initScrollReaders();
  });

  // Pro "Hide File URL" mode: fetches the (stable, permanent) stream token
  // via ajax instead of it ever being printed into the page's own markup,
  // then fetches the actual PDF bytes itself and hands the viewer/iframe a
  // blob: URL instead of the real one. A blob: URL alone is NOT tab-locked —
  // as long as it hasn't been revoked and the creating tab is still open, it
  // stays resolvable from anywhere it's pasted, same-browser or not. The
  // actual protection is revoking it (see revokeBlobUrlSoon below) right
  // after the consuming element has grabbed the bytes it needs — a revoked
  // blob: URL fails everywhere, including the original tab, while an
  // already-loaded resource keeps working since it already has its own copy
  // of the data. Not proof against a deliberately scripted request replaying
  // a stolen Referer header directly against the token endpoint — this
  // raises the bar against casual copy/paste and "view source" link
  // sharing, nothing more.
  function revokeBlobUrlSoon(blobUrl) {
    // A fixed delay, not a load/ready event, because pdf.js's own paging
    // (inside 3dflipbook, a vendored/minified library we don't patch) can
    // re-request the same blob: URL well after the initial page renders —
    // e.g. a reader flipping deep into a long book minutes later — and
    // revoking too early would break that, not just block copy/paste.
    // Trade-off, on purpose: this closes the "stays copyable for as long as
    // the tab is open" gap, but a fast copy within this window still works,
    // and a document a reader takes longer than this to page through could
    // theoretically hit a revoked URL on a not-yet-loaded page. No revoke
    // at all (the previous behavior) is worse — indefinite exposure — so
    // this is the safer default until 3dflipbook exposes a real
    // "fully loaded" callback we can hook instead of a guessed delay.
    setTimeout(function () {
      URL.revokeObjectURL(blobUrl);
    }, 30000);
  }

  // Fetches the full PDF once and hands back both a blob: URL (for the
  // iframe — the browser's own native PDF viewer, unaffected by the bug
  // below) and the raw bytes (for the flipbook — see startFlipbook's use of
  // pdfOpenOptions.data). 3dflipbook's own bundled Utils.normalizeUrl() does
  // a naive split('/') same-host check that corrupts ANY blob: URL handed
  // to it (blob: URLs embed the page's own origin, which always trips that
  // check) — it strips the "blob:" scheme entirely, leaving a URL that
  // doesn't exist, hence 3dflipbook's own "Missing PDF" error. That's a bug
  // in the vendored library itself (not something we patch there — see
  // CLAUDE.md), so instead of relying on a URL at all for the flipbook path,
  // we pass pdf.js the already-fetched bytes directly via pdfOpenOptions.data
  // — pdf.js only sets up network/URL-based fetching when no data is given,
  // so this sidesteps the bug entirely.
  var protectedPdfCache = {};

  function preloaderHtml() {
    return '<div class="pdfev-preloader" role="status" aria-label="Loading">' +
      '<div class="book-frame"><div class="left-page"></div><div class="right-page"></div>' +
      '<div class="flipping-page page-1"></div><div class="flipping-page page-2"></div><div class="flipping-page page-3"></div></div></div>';
  }

  function unmaskBytes(arrayBuffer, keyB64) {
    var key = Uint8Array.from(atob(keyB64), function (c) { return c.charCodeAt(0); });
    var bytes = new Uint8Array(arrayBuffer);
    for (var i = 0, k = key.length; i < bytes.length; i++) {
      bytes[i] ^= key[i % k];
    }
    return arrayBuffer;
  }

  // One shared download per PDF per page view: the flipbook and the scroll
  // reader both get the same bytes instead of fetching the file twice.
  function fetchProtectedPdf(post_id, callback) {
    if (!protectedPdfCache[post_id]) {
      protectedPdfCache[post_id] = loadProtectedPdf(post_id);
    }
    protectedPdfCache[post_id].then(function (result) {
      // Hand each consumer its own copy — pdf.js may transfer (detach) the
      // buffer it is given to its worker.
      callback(result ? { blobUrl: result.blobUrl, arrayBuffer: result.arrayBuffer.slice(0) } : null);
    });
  }

  // A page served from a full-page cache can carry an expired nonce; on a
  // 403 fetch a fresh one once and retry.
  function refreshNonce() {
    return fetch(pdfevFronend.ajaxurl, {
      method: 'POST',
      body: new URLSearchParams({ action: 'pdfev_refresh_nonce' }),
      credentials: 'same-origin',
      cache: 'no-store'
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (j && j.success && j.data && j.data.nonce) pdfevFronend.ajaxnonce = j.data.nonce;
    });
  }

  function loadProtectedPdf(post_id, retried) {
    // Request already started inline next to the viewer markup?
    var pre = !retried && window.__pdfevPrefetch && window.__pdfevPrefetch[post_id];
    if (pre) {
      delete window.__pdfevPrefetch[post_id];
      return pre.then(function (res) {
        return res ? handleProtectedResponse(res, post_id, false) : loadProtectedPdf(post_id, false, true);
      });
    }
    var body = new URLSearchParams({
      action: 'pdfev_get_stream_token',
      ajaxnonce: pdfevFronend.ajaxnonce,
      post_id: post_id,
      inline: '1'
    });
    return fetch(pdfevFronend.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store' })
      .then(function (res) { return handleProtectedResponse(res, post_id, retried); });
  }

  // The ebook shelf's page-2 preview (further down) uses the same protected
  // request. It reuses bytes the viewer already holds, otherwise loads them
  // uncached: it renders one page and lets the bytes go.
  window.pdfevLoadProtectedPdf = function (post_id) {
    if (protectedPdfCache[post_id]) {
      return protectedPdfCache[post_id].then(function (r) {
        return r ? { blobUrl: r.blobUrl, arrayBuffer: r.arrayBuffer.slice(0) } : null;
      });
    }
    return loadProtectedPdf(post_id);
  };

  function handleProtectedResponse(res, post_id, retried) {
    return Promise.resolve(res)
      .then(function (res) {
        if (res.status === 403 && !retried) {
          return refreshNonce().then(function () { return { retry: true }; });
        }
        if (!res.ok) throw new Error('Protected PDF request failed');
        return res;
      })
      .then(function (res) {
        if (res.retry) return loadProtectedPdf(post_id, true);
        var type = res.headers.get('Content-Type') || '';
        // Add-ons that answer with the bytes directly (Pro Lockdown): masked
        // payload, key in a header — no second request, no blob: URL.
        if (type.indexOf('application/octet-stream') === 0) {
          var key = res.headers.get('X-Pdfev-Key');
          return res.arrayBuffer().then(function (buf) {
            return { blobUrl: null, arrayBuffer: key ? unmaskBytes(buf, key) : buf };
          });
        }
        // Otherwise a JSON ticket with a URL to fetch (Hide File URL).
        return res.json().then(function (response) {
          if (!response.success || !response.data || !response.data.url) return null;
          return fetch(response.data.url, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) {
              if (!r.ok) throw new Error('Protected PDF fetch failed');
              return r.arrayBuffer();
            })
            .then(function (buf) {
              if (response.data.key) unmaskBytes(buf, response.data.key);
              if (response.data.no_blob) return { blobUrl: null, arrayBuffer: buf };
              var blobUrl = URL.createObjectURL(new Blob([buf], { type: 'application/pdf' }));
              revokeBlobUrlSoon(blobUrl);
              return { blobUrl: blobUrl, arrayBuffer: buf };
            });
        });
      })
      .catch(function () { return null; });
  }

  function initializeProtectedIframes() {
    $('.pdf-viewer[data-pdfev-protected="yes"]').each(function () {
      let $iframe = $(this);
      let post_id = $iframe.data('id');
      fetchProtectedPdf(post_id, function (result) {
        if (result && result.blobUrl) $iframe.attr('src', result.blobUrl);
      });
    });
  }

  // ===Scroll reader (the "Traditional" view)===
  // pdf.js renders each page onto a canvas, lazily as it nears the viewport.
  // Same look and behaviour in every browser (phones included), and no
  // browser PDF viewer with its own Save/Print buttons. In Pro's protected
  // mode the bytes come from fetchProtectedPdf(), never from a printed URL.
  function initScrollReaders() {
    $('.pdfev-scroll-reader').each(function () {
      var $reader = $(this);
      if ($reader.data('pdfevScroll') || !$reader.is(':visible')) return;
      $reader.data('pdfevScroll', true);
      if (typeof pdfjsLib === 'undefined') return;
      if (!pdfjsLib.GlobalWorkerOptions.workerSrc) {
        pdfjsLib.GlobalWorkerOptions.workerSrc = pdfevFronend.pdfevurl + 'vendor/pdf/pdf.worker.min.js';
      }
      var open = function (source) {
        pdfjsLib.getDocument(source).promise.then(function (pdf) {
          buildScrollReader($reader, pdf);
        }).catch(function () {
          $reader.find('.pdfev-scroll-loading').text(pdfevFronend.scroll_error_text || 'This PDF could not be loaded.');
        });
      };
      if ($reader.data('pdfev-protected') === 'yes') {
        fetchProtectedPdf($reader.data('id'), function (result) {
          if (result) open({ data: new Uint8Array(result.arrayBuffer) });
          else $reader.find('.pdfev-scroll-loading').text(pdfevFronend.load_error_text || 'This PDF could not be loaded. Please reload the page.');
        });
      } else {
        // Range first; one plain full download if the host breaks partial responses.
        var readerUrl = $reader.data('pdfev-url');
        pdfjsLib.getDocument(window.pdfevPdfParams(readerUrl)).promise.then(function (pdf) {
          buildScrollReader($reader, pdf);
        }).catch(function () {
          open(window.pdfevPdfParams(readerUrl, true));
        });
      }
    });
  }

  function buildScrollReader($reader, pdf) {
    var $pages = $reader.find('.pdfev-scroll-pages');
    var zoom = 1;
    var pageEls = [];
    var renderTokens = [];

    $reader.find('.pdfev-scroll-total').text(pdf.numPages);
    $pages.empty();

    for (var i = 1; i <= pdf.numPages; i++) {
      var el = document.createElement('div');
      el.className = 'pdfev-scroll-page';
      el.setAttribute('data-page', i);
      el.setAttribute('aria-label', 'Page ' + i);
      $pages[0].appendChild(el);
      pageEls.push(el);
    }

    // Page boxes are sized from page 1 so the scrollbar is right before any
    // page renders; each page corrects its own height once it is drawn.
    var ratio = 1.414;
    // Fit width = the scroll area minus its own side padding (read from CSS,
    // so the phone layout's tighter padding is used automatically).
    function width() {
      var cs = window.getComputedStyle($pages[0]);
      var inner = $pages[0].clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
      return Math.max(120, inner * zoom);
    }
    function sizeBoxes() {
      var w = width();
      pageEls.forEach(function (el) {
        el.style.width = w + 'px';
        el.style.height = (w * (el._ratio || ratio)) + 'px';
      });
      $reader.find('.pdfev-scroll-zoom').text(Math.round(zoom * 100) + '%');
    }

    function renderPage(el) {
      var n = parseInt(el.getAttribute('data-page'), 10);
      var token = (renderTokens[n] || 0) + 1;
      renderTokens[n] = token;
      pdf.getPage(n).then(function (page) {
        var base = page.getViewport({ scale: 1 });
        el._ratio = base.height / base.width;
        var w = width();
        el.style.height = (w * el._ratio) + 'px';
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        var viewport = page.getViewport({ scale: (w / base.width) * dpr });
        var canvas = document.createElement('canvas');
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        return page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise.then(function () {
          if (renderTokens[n] !== token) return; // a newer zoom level won
          el.innerHTML = '';
          el.appendChild(canvas);
          el.setAttribute('data-rendered', 'yes');
        });
      });
    }

    var lazy = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting && entry.target.getAttribute('data-rendered') !== 'yes') {
          renderPage(entry.target);
        }
      });
    }, { root: $pages[0], rootMargin: '800px 0px' });

    var visible = {};
    var tracker = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        visible[entry.target.getAttribute('data-page')] = entry.intersectionRatio;
      });
      var best = 1, bestRatio = -1;
      Object.keys(visible).forEach(function (k) {
        if (visible[k] > bestRatio) { bestRatio = visible[k]; best = k; }
      });
      $reader.find('.pdfev-scroll-current').text(best);
    }, { root: $pages[0], threshold: [0, 0.25, 0.5, 0.75, 1] });

    sizeBoxes();
    pageEls.forEach(function (el) { lazy.observe(el); tracker.observe(el); });

    function rerender() {
      sizeBoxes();
      pageEls.forEach(function (el) {
        if (el.getAttribute('data-rendered') === 'yes') {
          el.removeAttribute('data-rendered');
          renderPage(el);
        }
      });
    }

    $reader.on('click', '.pdfev-scroll-btn', function () {
      var action = $(this).data('action');
      if (action === 'zoom-in') zoom = Math.min(3, Math.round((zoom + 0.25) * 100) / 100);
      if (action === 'zoom-out') zoom = Math.max(0.5, Math.round((zoom - 0.25) * 100) / 100);
      if (action === 'fit') zoom = 1;
      if (action === 'fullscreen') {
        var node = $reader[0];
        if (document.fullscreenElement) { document.exitFullscreen(); }
        else if (node.requestFullscreen) { node.requestFullscreen(); }
        return;
      }
      rerender();
    });

    // Re-fit whenever the reader's own width changes (rotation, sidebar,
    // the reader being shown after it was built) — not just window resize.
    var resizeTimer, lastWidth = $pages[0].clientWidth;
    var refit = function () {
      if ($pages[0].clientWidth === lastWidth) return;
      lastWidth = $pages[0].clientWidth;
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(rerender, 150);
    };
    if (window.ResizeObserver) {
      new ResizeObserver(refit).observe($pages[0]);
    } else {
      $(window).on('resize', refit);
    }
    document.addEventListener('fullscreenchange', function () { setTimeout(rerender, 100); });

    // The pages are canvases already; this just stops the casual
    // right-click → "Save image as…" on a single page.
    $pages.on('contextmenu', 'canvas', function (e) { e.preventDefault(); });

    $reader.trigger('pdfev:scroll-reader-ready', [pdf]);
  }

  // $scope: only the viewers inside it (the Flipbook/Traditional switch
  // passes its own section); all of them on page load.
  function initializeFlipbook($scope) {
      ($scope ? $scope.find('.pdfev-3dbook-viewer') : $('.pdfev-3dbook-viewer')).each(function () {
      let $viewer = $(this);
      // Back from the Traditional view: a book that was built while visible
      // is still there, on the reader's page — keep it. One built while
      // hidden (Traditional is the default view) has no size; shut it down
      // and build it again now that it shows. Building over a running book
      // used to leave the old one rendering into a lost WebGL context (a
      // stream of three.js errors, another download of the PDF, and one more
      // context per switch, which browsers cap).
      let oldBook = $viewer.data('pdfevBook');
      if (oldBook) {
        if ($viewer.data('pdfevBuiltVisible')) return;
        try { if (oldBook.dispose) oldBook.dispose(); } catch (err) {}
        $viewer.removeData('pdfevBook').empty();
      }
      $viewer.data('pdfevBuiltVisible', $viewer.is(':visible'));
      let post_id = $viewer.data('id');
      let pdfURL = $viewer.data('pdfev-url');
      let isProtected = $viewer.data('pdfev-protected') === 'yes';
      // Reading direction is each document's own setting (metabox).
      let docRtl = $viewer.data('pdfev-rtl') === 'yes';

      if (!pdfURL && !isProtected) return;

      // Add-on flag (Pro): on narrow screens always open in single-page view.
      // The library's own "mobile" test is based on the stage's diagonal, which
      // a tall phone stage can exceed, so it is forced here by viewport width.
      function mobileControls(proOptions) {
        var controls = $.extend(true, {}, proOptions.controlsProps || {});
        if (proOptions.mobileSinglePage && window.matchMedia && window.matchMedia('(max-width: 767px)').matches) {
          controls.actions = controls.actions || {};
          controls.actions.cmdSinglePage = $.extend({}, controls.actions.cmdSinglePage, { active: true, activeForMobile: true });
        }
        return $.isEmptyObject(controls) ? undefined : controls;
      }

      function startFlipbook(resolvedUrl, pdfBytes, openOptions, onOpenError) {
        // Pro flipbook options — free/unlicensed installs never receive
        // pdfevFronend.flipbookOptions at all, so proOptions stays {} below,
        // leaving today's defaults untouched.
        let proOptions = pdfevFronend.flipbookOptions || {};
        let skinFile = proOptions.skinFile || "short-black-book-view.css";
        let skinCss = jsData.urls["css/" + skinFile];
        // The template is built from the CSS text embedded in jsData, and only
        // the stock skin (dark, compact toolbar) is embedded there. The light
        // and full-toolbar skins in vendor/3dflipbook/css/ were written for an
        // older template (their rules target .flip-book, the current template
        // is .main), and a skin with no text at all blanked the whole viewer.
        // So those skins are the stock skin plus our own layers
        // (assets/css/flipbook-skins/), which the server sends as skinCss for
        // the selected skin only (add_flipbook_skin_layers() in PHP). The
        // stock text stays first: its leading json-data comment is read by
        // the library.
        if (!skinCss) {
          skinFile = "short-black-book-view.css";
          skinCss = jsData.urls["css/" + skinFile] + (proOptions.skinCss ? "\n" + proOptions.skinCss : "");
        }
        // The stock skin's thumbnail spinner points at images/light-loader.gif,
        // which the library never shipped: a 404 every time the Thumbnails
        // panel loads, and no spinner. Draw the spinner in CSS instead.
        skinCss += "\n.thumbnails .loading::after{background-image:none;box-sizing:border-box;" +
          "border:3px solid rgba(128,128,128,.25);border-top-color:rgba(128,128,128,.85);" +
          "border-radius:50%;animation:pdfev-thumb-spin .8s linear infinite}" +
          "@keyframes pdfev-thumb-spin{from{transform:translate(-50%,-50%) rotate(0)}" +
          "to{transform:translate(-50%,-50%) rotate(360deg)}}" +
          // Its bookmark arrows are also the wrong way round: a closed group
          // points down and an open one points right. Closed → right, open → down.
          "\n.bookmarks .togle i{transform:rotateZ(90deg)}.bookmarks .togle.minimized i{transform:rotateZ(0deg)}";

        // The toolbar's Download button (an add-on switches it on) only
        // shows once the library has a downloadURL. Only documents that offer
        // downloads carry data-pdfev-download; the click itself goes through
        // pdfevToolbarDownload() (see `ready` below), so "protected" never
        // has to be a real link here.
        let controls = mobileControls(proOptions);
        let downloadLink = $viewer.attr('data-pdfev-download');
        if (downloadLink) {
          controls = controls || {};
          controls.downloadURL = downloadLink === 'protected' ? '#' : downloadLink;
        }

        let options = {
          pdf: resolvedUrl,
          page: 1, // or customize per book
          // 3dflipbook's own top-level options only recognize a fixed set of
          // keys (pdf, page, bookStyle, controlsProps, propertiesCallback,
          // template, pdfOpenOptions, ...) — anything else (rtl, page mode,
          // autoplay speed, background color) is silently ignored unless
          // applied through propertiesCallback below, which is the one
          // place the library actually reads/merges custom overrides into
          // its computed book properties.
          bookStyle: proOptions.style || 'volume',
          controlsProps: controls,
          propertiesCallback: function (props) {
            // Reading direction: the document's own setting (docRtl above).
            props.rtl = docRtl;
            if (typeof proOptions.singlePageMode !== 'undefined') {
              props.singlePageMode = proOptions.singlePageMode;
            }
            if (typeof proOptions.autoPlayDuration !== 'undefined') {
              props.autoPlayDuration = proOptions.autoPlayDuration;
            }
            if (proOptions.backgroundColor) {
              props.backgroundColor = proOptions.backgroundColor;
            }
            return props;
          },
          ready: function (scene) {
            // Bookmarks and links resolve their page through the pdf.js
            // document: patch it as soon as it exists (pdfevPatchPdfDoc()).
            var src = scene && scene.pdfLinksHandler && scene.pdfLinksHandler.pdf;
            if (src && typeof src.getHandler === 'function') {
              src.getHandler(window.pdfevPatchPdfDoc);
              // "Open Bookmarks on Load" (site-wide, per PDF or toc_open in the
              // shortcode): only when this PDF has bookmarks, the panel is
              // switched on, and the viewer is wide enough that the panel
              // doesn't cover the whole book (so never on phones).
              var tocAction = controls && controls.actions && controls.actions.cmdToc;
              if ($viewer.attr('data-pdfev-toc-open') === 'yes' && $viewer.width() >= 768 &&
                  !(tocAction && tocAction.enabled === false)) {
                src.getHandler(function (doc) {
                  doc.getOutline().then(function (outline) {
                    var ctrl = scene.ctrl;
                    if (outline && outline.length && ctrl && ctrl.tocCtrl && !ctrl.tocCtrl.visible) {
                      ctrl.tocCtrl.setActiveTab('bookmarks');
                      // Marks this open as intended, for an add-on toolbar
                      // that closes panels it didn't open itself. Cleared
                      // once that check (a MutationObserver) has run.
                      $viewer.attr('data-pdfev-toc-auto', '1');
                      ctrl.cmdToc();
                      setTimeout(function () { $viewer.removeAttr('data-pdfev-toc-auto'); }, 0);
                    }
                  }).catch(function () {});
                });
              }
            }
            // The library's own cmdSave just opens downloadURL; route it
            // through the page's download path (counter, protected links).
            if (downloadLink && scene && scene.ctrl) {
              scene.ctrl.cmdSave = function () {
                window.pdfevToolbarDownload($viewer);
              };
            }
          },
          template: function () {
            return {
              html: [
                {
                  url: pdfevFronend.pdfevurl + "vendor/3dflipbook/templates/default-book-view.html",
                  data: jsData.urls["templates/default-book-view.html"],
                },
              ],
              script: [
                {
                  url: pdfevFronend.pdfevurl + "vendor/3dflipbook/js/default-book-view.js",
                  data: jsData.urls["js/default-book-view.js"],
                },
              ],
              styles: [
                {
                  url: pdfevFronend.pdfevurl + "vendor/3dflipbook/css/font-awesome.min.css",
                  data: jsData.urls["css/font-awesome.min.css"],
                },
                {
                  url: pdfevFronend.pdfevurl + "vendor/3dflipbook/css/" + skinFile,
                  data: skinCss,
                },
              ],
              sounds: {
                startFlip: pdfevFronend.pdfevurl + "vendor/3dflipbook/sounds/start-flip.mp3",
                endFlip: pdfevFronend.pdfevurl + "vendor/3dflipbook/sounds/end-flip.mp3",
              },
              init: undefined,
            };
          },
        };

        // Bypass 3dflipbook's own normalizeUrl() bug (see fetchProtectedPdf's
        // comment above) by giving pdf.js the already-fetched bytes directly
        // instead of relying on the (corrupted) blob: URL for loading.
        if (openOptions) {
          options.pdfOpenOptions = openOptions;
        } else if (pdfBytes) {
          options.pdfOpenOptions = { data: new Uint8Array(pdfBytes) };
        } else {
          // 3dflipbook's default pdf.js config leaves HTTP Range requests
          // enabled (disableRange: false) so it can lazily fetch pages on
          // demand. Some hosts/CDNs (seen on Pantheon, and others that
          // gzip-compress or otherwise mangle Range responses for PDF
          // files) advertise Range support but return bytes that don't
          // match what pdf.js's xref table expects, which surfaces as a
          // "Bad end offset" parse error and a blank viewer. Forcing a
          // single plain full-file fetch sidesteps that whole class of
          // host/CDN Range bugs at the cost of not lazily streaming very
          // large PDFs.
          options.pdfOpenOptions = window.pdfevPdfParams(resolvedUrl, true);
        }
        if (onOpenError) {
          options.error = onOpenError;
        }

        let book = $viewer.FlipBook(options);
        $viewer.data('pdfevBook', book);
        return book;
      }

      var pdfSize = parseInt($viewer.attr('data-pdfev-size'), 10) || 0;
      if (isProtected && pdfSize > 0 && typeof pdfjsLib !== 'undefined' && pdfjsLib.PDFDataRangeTransport) {
        // Start the flipbook right away (full stage, toolbar and its own
        // "PDF is Loading" state) and feed pdf.js the protected bytes through
        // a range transport the moment they arrive.
        var transport = new pdfjsLib.PDFDataRangeTransport(pdfSize, null);
        var fullBytes = null, pendingRanges = [];
        transport.requestDataRange = function (begin, end) {
          if (fullBytes) transport.onDataRange(begin, fullBytes.subarray(begin, end));
          else pendingRanges.push([begin, end]);
        };
        startFlipbook('protected.pdf', null, { range: transport, length: pdfSize, disableAutoFetch: false, disableStream: true });
        fetchProtectedPdf(post_id, function (result) {
          if (!result) {
            $viewer.html('<div class="pdfev-load-error">' + (pdfevFronend.load_error_text || 'This PDF could not be loaded. Please reload the page.') + '</div>');
            return;
          }
          fullBytes = new Uint8Array(result.arrayBuffer);
          transport.onDataProgress(fullBytes.length, fullBytes.length);
          transport.onDataProgressiveRead(fullBytes);
          transport.onDataProgressiveDone();
          pendingRanges.forEach(function (r) { transport.onDataRange(r[0], fullBytes.subarray(r[0], r[1])); });
          pendingRanges = [];
        });
      } else if (isProtected) {
        // No size known: the bytes are fetched before the flipbook starts,
        // so show a loader in the meantime.
        $viewer.html(preloaderHtml());
        fetchProtectedPdf(post_id, function (result) {
          if (result) {
            $viewer.empty();
            startFlipbook(result.blobUrl || 'protected.pdf', result.arrayBuffer);
          } else {
            $viewer.html('<div class="pdfev-load-error">' + (pdfevFronend.load_error_text || 'This PDF could not be loaded. Please reload the page.') + '</div>');
          }
        });
      } else {
        // Range first (pdfevPdfParams()). If pdf.js can't open the file that
        // way (a host that mangles partial responses), start the book again
        // with one plain full download.
        var rangeBook = startFlipbook(pdfURL, null, window.pdfevPdfParams(pdfURL), function (e) {
          if (window.console) console.warn('[pdfev] Range loading failed, retrying with a full download.', e);
          try { if (rangeBook && rangeBook.dispose) rangeBook.dispose(); } catch (err) {}
          $viewer.empty();
          startFlipbook(pdfURL);
        });
      }
    });
  }


})(jQuery);

// ============load more for archive===========
(function($) {
  $(document).on('click', '.pdfev-load-more-button', function(e) {
    e.preventDefault();
    var $button = $(this);
    var template = $button.data('template');
    var nextPage = parseInt($button.data('next-page')) || 2;
    var category = $button.data('category') || '';
    var limit = $button.data('limit') || '';
    var order = $button.data('order') || '';
    var read = $button.data('read') || '';
    var download = $button.data('download') || '';
    var showDescription = $button.data('show-description') || '';
    var showAuthor = $button.data('show-author') || '';
    var showPublisher = $button.data('show-publisher') || '';
    var showYear = $button.data('show-year') || '';
    var showEdition = $button.data('show-edition') || '';
    var year = $button.data('year') || '';
    $button.prop('disabled', true).text(pdfevFronend.load_more_loading_text || 'Loading...');

    $.ajax({
      url: pdfevFronend.ajaxurl,
      type: 'POST',
      dataType: 'json',
      data: {
        action: 'pdfev_load_more_archive',
        ajaxnonce: pdfevFronend.ajaxnonce,
        template: template,
        page: nextPage,
        category: category,
        limit: limit,
        order: order,
        read: read,
        download: download,
        show_description: showDescription,
        show_author: showAuthor,
        show_publisher: showPublisher,
        show_year: showYear,
        show_edition: showEdition,
      },
      success: function(response) {
        if (response.success) {
          var html = response.data.html || '';
          if (template === 'list') {
            $button.closest('.archive-list-style').find('.pdfev-load-more-items').append(html);
          } else if (template === 'grid') {
            $button.closest('.archive-grid-style').find('.pdfev-load-more-items').append(html);
          } else if (template === 'ebook') {
            $button.closest('.archive-ebook-style').find('.pdfev-load-more-items').append(html);
          } else if (template === 'newsletter') {
            var target = $('#year-' + year).find('tbody');
            if (target.length === 0) {
              target = $('#year-' + year);
            }
            target.append(html);
          }
          $(document).trigger('pdfev:items-added');
          if (response.data.has_more) {
            $button.data('current-page', response.data.next_page);
            $button.data('next-page', response.data.next_page + 1);
            $button.prop('disabled', false).text(pdfevFronend.load_more_text || 'Load More');
          } else {
            $button.hide();
          }
        } else {
          $button.prop('disabled', false).text(pdfevFronend.load_more_text || 'Load More');
          console.log(response.data || response);
        }
      },
      error: function() {
        $button.prop('disabled', false).text(pdfevFronend.load_more_text || 'Load More');
      }
    });
  });
})(jQuery);

// ============ebook grid: real page-2 preview on hover===========
// Page 2 is rendered ahead of time: books near the viewport are queued and
// rendered in the background (two at a time), so the page is already there
// when the cover swings open. Hovering a book that isn't done yet starts it
// right away. On Data Saver / 2G connections nothing is preloaded; a book
// renders only when hovered, as before.
(function ($) {
  var SEL = '.archive-ebook-style .grid-item .image';
  var MAX_BUSY = 2;
  var conn = navigator.connection || {};
  var preload = 'IntersectionObserver' in window && !conn.saveData && !/(^|-)2g$/.test(conn.effectiveType || '');
  var workerConfigured = false;
  var hoverTimers = new WeakMap();
  var queue = [];
  var busy = 0;
  var observer = null;

  function ensureWorker() {
    if (workerConfigured || typeof pdfjsLib === 'undefined') return;
    // The archive/ebook grid never instantiates 3dflipbook (that only
    // happens on the single-view page), so nothing else has pointed pdf.js
    // at a worker script yet — without this it silently falls back to a
    // slower in-thread "fake worker".
    pdfjsLib.GlobalWorkerOptions.workerSrc = pdfevFronend.pdfevurl + 'vendor/pdf/pdf.worker.min.js';
    workerConfigured = true;
  }

  // What to hand pdf.js for this book, or null.
  function pdfSource($image) {
    // Protected files (an add-on's Hide File URL / Lockdown): no URL in the
    // markup — the bytes come from the same on-demand request the viewer uses.
    if ($image.attr('data-pdfev-protected') === 'yes') {
      if (typeof window.pdfevLoadProtectedPdf !== 'function') return Promise.resolve(null);
      return window.pdfevLoadProtectedPdf($image.attr('data-pdfev-id')).then(function (r) {
        return r ? { data: new Uint8Array(r.arrayBuffer) } : null;
      });
    }
    var url = $image.attr('data-pdfev-src');
    if (!url) return Promise.resolve(null);
    // Range requests: pdf.js fetches the cross-reference table and what page
    // 2 needs instead of the whole file. Servers without Range support just
    // send the whole file, as before.
    return Promise.resolve({ url: url, disableAutoFetch: true, disableStream: true });
  }

  // Open the PDF, render page 2 (page 1 for a single-page file) to a canvas,
  // and free pdf.js's copy of the document either way.
  function renderToCanvas(params, $image) {
    var task = pdfjsLib.getDocument(params);
    return task.promise.then(function (pdf) {
      return pdf.getPage(pdf.numPages > 1 ? 2 : 1);
    }).then(function (page) {
      var containerWidth = $image.width() || 170;
      var baseViewport = page.getViewport({ scale: 1 });
      var scale = (containerWidth / baseViewport.width) * 2; // 2x for retina sharpness

      var viewport = page.getViewport({ scale: scale });
      var canvas = document.createElement('canvas');
      canvas.width = Math.ceil(viewport.width);
      canvas.height = Math.ceil(viewport.height);

      return page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise.then(function () {
        return canvas;
      });
    }).then(function (canvas) {
      task.destroy();
      return canvas;
    }, function (err) {
      task.destroy();
      throw err;
    });
  }

  function renderPagePeek($image) {
    if ($image.data('pdfevPeekState') || typeof pdfjsLib === 'undefined') return Promise.resolve();
    $image.data('pdfevPeekState', 'loading'); // rendering, done, or failed once
    ensureWorker();

    var $pages = $image.find('.pages');

    return pdfSource($image).then(function (params) {
      if (!params) throw new Error('No PDF source');
      return renderToCanvas(params, $image).catch(function (err) {
        // Some hosts/CDNs mangle Range responses ("Bad end offset", the
        // reason the viewer itself loads whole files): retry once that way.
        if (!params.url) throw err;
        return renderToCanvas({ url: params.url, disableRange: true, disableStream: true }, $image);
      });
    }).then(function (canvas) {
      $pages.empty().append(canvas).addClass('pdfev-pages-rendered');
      $image.data('pdfevPeekState', 'done');
    }).catch(function () {
      // A blocked host, corrupt file or failed request shouldn't leave a
      // spinner turning forever: the panel settles to a plain page.
      $pages.addClass('pdfev-pages-failed');
      $image.data('pdfevPeekState', 'failed');
    });
  }

  function pump() {
    while (busy < MAX_BUSY && queue.length) {
      var $image = queue.shift();
      if ($image.data('pdfevPeekState')) continue;
      busy++;
      renderPagePeek($image).then(function () { busy--; pump(); });
    }
  }

  function observe() {
    if (!preload) return;
    if (!observer) {
      observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) return;
          observer.unobserve(entry.target);
          queue.push($(entry.target));
        });
        pump();
      }, { rootMargin: '300px 0px' });
    }
    $(SEL).each(function () {
      if (!$(this).data('pdfevPeekState')) observer.observe(this);
    });
  }

  $(document).on('mouseenter', SEL, function () {
    var el = this;
    var $image = $(el);
    if ($image.data('pdfevPeekState')) return;
    // Without preloading, a short delay so quickly scanning across the
    // shelf doesn't fetch and render every cover the mouse passes over.
    var timer = setTimeout(function () {
      renderPagePeek($image);
    }, preload ? 0 : 220);
    hoverTimers.set(el, timer);
  });

  $(document).on('mouseleave', SEL, function () {
    var timer = hoverTimers.get(this);
    if (timer) clearTimeout(timer);
  });

  // Start once the page itself has finished loading, so previews never
  // compete with the page's own images and scripts; Load More adds more.
  if (document.readyState === 'complete') {
    observe();
  } else {
    $(window).on('load', observe);
  }
  $(document).on('pdfev:items-added', observe);
})(jQuery);

// ============metabox scripts========
