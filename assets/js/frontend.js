(function () {
	'use strict';

	if (typeof skshcoTracking === 'undefined' || !skshcoTracking.postId) {
		return;
	}

	var postId = skshcoTracking.postId;
	var countCacheKey = 'skshco_cnt_' + postId;
	var sharePendingSync = false;

	function formatCount(n) {
		n = Math.max(0, Number(n) || 0);
		var units = [
			{ value: 1000000000, suffix: 'B' },
			{ value: 1000000, suffix: 'M' },
			{ value: 1000, suffix: 'K' },
		];

		for (var i = 0; i < units.length; i++) {
			if (n < units[i].value) {
				continue;
			}
			var short = n / units[i].value;
			var formatted = short >= 10 ? String(Math.floor(short)) : short.toFixed(1);
			return formatted.replace(/\.0$/, '') + units[i].suffix;
		}

		return String(n);
	}

	function saveCachedCount(n, formatted) {
		try {
			sessionStorage.setItem(
				countCacheKey,
				JSON.stringify({
					count: Number(n) || 0,
					formatted: formatted || formatCount(n),
					ts: Date.now(),
				})
			);
		} catch (e) {}
	}

	function markViewed() {
		try {
			localStorage.setItem('skshco_pv_' + postId, String(Date.now()));
		} catch (e) {}
	}

	function updateAllCounts(n, formatted, persist) {
		n = Number(n) || 0;
		// Never let a late or stale response pull the visible number backwards.
		var firstBar = document.querySelector(
			'.skshco-share-bar[data-post-id="' + String(postId) + '"]'
		);
		if (firstBar) {
			var shownCount = Number(firstBar.getAttribute('data-share-total')) || 0;
			if (n < shownCount) {
				n = shownCount;
				formatted = null;
			}
		}
		var label = formatted || formatCount(n);
		var matchingBars = document.querySelectorAll(
			'.skshco-share-bar[data-post-id="' + String(postId) + '"]'
		);

		if (matchingBars.length) {
			matchingBars.forEach(function (bar) {
				bar.setAttribute('data-share-total', String(n));
				bar.querySelectorAll('.skshco-share-count__value').forEach(function (el) {
					el.textContent = label;
				});
			});
		} else {
			document.querySelectorAll('.skshco-share-count__value').forEach(function (el) {
				el.textContent = label;
			});
			document.querySelectorAll('.skshco-share-bar').forEach(function (bar) {
				bar.setAttribute('data-share-total', String(n));
			});
		}

		if (persist !== false) {
			saveCachedCount(n, label);
		}
	}

	// Prevent cached-HTML flash-back on page reload while live sync completes
	(function applyInitialCachedFloor() {
		try {
			var raw = sessionStorage.getItem(countCacheKey);
			if (!raw) {
				return;
			}
			var parsed = JSON.parse(raw);
			if (!parsed || typeof parsed.count === 'undefined') {
				return;
			}
			// Valid for 10 minutes in this tab session until live server sync finishes
			if (parsed.ts && (Date.now() - parsed.ts) > 600000) {
				return;
			}
			var firstBar = document.querySelector(
				'.skshco-share-bar[data-post-id="' + String(postId) + '"]'
			);
			var domCount = firstBar ? Number(firstBar.getAttribute('data-share-total')) || 0 : 0;
			if (Number(parsed.count) > domCount) {
				updateAllCounts(parsed.count, parsed.formatted, false);
			}
		} catch (e) {}
	})();

	function fetchFreshCount(onDone) {
		var url =
			skshcoTracking.ajaxUrl +
			'?action=skshco_get_count&post_id=' +
			encodeURIComponent(String(postId)) +
			'&_=' +
			Date.now();

		fetch(url, {
			method: 'GET',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { Accept: 'application/json' },
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (res) {
				if (res && res.success && res.data) {
					if (res.data.nonce) {
						skshcoTracking.nonce = res.data.nonce;
					}
					if (!sharePendingSync && typeof res.data.count !== 'undefined') {
						updateAllCounts(res.data.count, res.data.formattedCount, true);
					}
					if (typeof onDone === 'function') {
						onDone(true);
					}
					return;
				}
				if (typeof onDone === 'function') {
					onDone(false);
				}
			})
			.catch(function () {
				if (typeof onDone === 'function') {
					onDone(false);
				}
			});
	}

	function sendViewRequest(isRetry) {
		var body =
			'action=skshco_record_view&post_id=' +
			encodeURIComponent(String(postId)) +
			'&nonce=' +
			encodeURIComponent(skshcoTracking.nonce || '');

		fetch(skshcoTracking.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body,
			keepalive: true,
		})
			.then(function (r) {
				if (r.status === 403 && !isRetry) {
					return r.text().then(function (txt) {
						if (txt === '-1' || txt.indexOf('"bot"') === -1) {
							fetchFreshCount(function (refreshed) {
								if (refreshed) {
									sendViewRequest(true);
								}
							});
						}
						return null;
					});
				}
				return r.json();
			})
			.then(function (res) {
				if (!res) {
					return;
				}
				if (res.success && res.data) {
					// Only burn the 24h window once the server actually recorded it.
					// Writing this before the request locked visitors out for a day
					// after any network or nonce failure.
					markViewed();
					if (res.data.nonce) {
						skshcoTracking.nonce = res.data.nonce;
					}
					if (!sharePendingSync && typeof res.data.count !== 'undefined') {
						updateAllCounts(res.data.count, res.data.formattedCount, true);
					}
				} else if (res.data && res.data.message === 'author_skip') {
					markViewed();
					fetchFreshCount();
				}
			})
			.catch(function () {
				fetchFreshCount();
			});
	}

	// Automatically record view once per 24h, or sync fresh count when already tracked / guarded
	(function syncAndRecordView() {
		var storageKey = 'skshco_pv_' + postId;
		var lastRecorded = null;
		var now = Date.now();

		try {
			lastRecorded = localStorage.getItem(storageKey);
		} catch (e) {
			lastRecorded = null;
		}

		// 24 hours expiry (86,400,000 ms)
		if (lastRecorded && (now - parseInt(lastRecorded, 10)) < 86400000) {
			fetchFreshCount();
			return;
		}

		// markViewed() runs only after the server confirms the write.
		sendViewRequest(false);
	})();

	function requestBody(network) {
		return (
			'action=skshco_record_share&post_id=' +
			encodeURIComponent(String(postId)) +
			'&nonce=' +
			encodeURIComponent(skshcoTracking.nonce || '') +
			'&network=' +
			encodeURIComponent(network)
		);
	}

	function sendRecord(network, isRetry) {
		var body = requestBody(network);

		fetch(skshcoTracking.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: body,
			keepalive: true,
		})
			.then(function (r) {
				if (r.status === 403 && !isRetry) {
					fetchFreshCount(function (refreshed) {
						if (refreshed) {
							sendRecord(network, true);
						}
					});
					return null;
				}
				return r.json();
			})
			.then(function (data) {
				if (data && data.success && data.data) {
					if (data.data.nonce) {
						skshcoTracking.nonce = data.data.nonce;
					}
					if (typeof data.data.count !== 'undefined') {
						sharePendingSync = true;
						// Delay the visible jump so the counter does not pop on click,
						// then pull the authoritative number instead of replaying a
						// count captured 35 seconds earlier.
						window.setTimeout(function () {
							sharePendingSync = false;
							fetchFreshCount();
						}, 35000);
					}
				}
			})
			.catch(function () {
				if (navigator.sendBeacon) {
					var data = new Blob([body], {
						type: 'application/x-www-form-urlencoded; charset=UTF-8',
					});
					navigator.sendBeacon(skshcoTracking.ajaxUrl, data);
				}
			});
	}

	var recordedLinks = typeof WeakSet !== 'undefined' ? new WeakSet() : null;

	function handleShareIntent(e) {
		var a = e.target.closest('.skshco-share-btn');
		if (!a) {
			return;
		}

		var now = Date.now();
		if (recordedLinks && recordedLinks.has(a)) {
			return;
		}
		if (!recordedLinks && a.skshcoRecordedUntil && a.skshcoRecordedUntil > now) {
			return;
		}

		var href = a.getAttribute('href');
		if (!href || href === '#') {
			return;
		}
		var m = a.className.match(/(?:^|\s)skshco-share-btn--([\w-]+)/);
		var network = m ? m[1] : '';
		if (!network) {
			return;
		}

		if (recordedLinks) {
			recordedLinks.add(a);
			window.setTimeout(function () {
				recordedLinks.delete(a);
			}, 1500);
		} else {
			a.skshcoRecordedUntil = now + 1500;
		}

		sendRecord(network, false);
	}

	document.addEventListener(
		'pointerdown',
		function (e) {
			handleShareIntent(e);
		},
		true
	);

	document.addEventListener(
		'touchstart',
		function (e) {
			handleShareIntent(e);
		},
		true
	);

	document.addEventListener(
		'click',
		function (e) {
			handleShareIntent(e);
		},
		true
	);

	// -------------------------------------------------------------------------
	// bfcache restore (mobile Safari / Chrome)
	// A page restored from the back-forward cache does not re-run this script,
	// so the count on screen can be stale until it is explicitly re-synced.
	// -------------------------------------------------------------------------
	window.addEventListener('pageshow', function (event) {
		if (event.persisted) {
			fetchFreshCount();
		}
	});

	// -------------------------------------------------------------------------
	// Smart Collision Avoidance: Stop & Hide before footer and content end
	// -------------------------------------------------------------------------
	function initCollisionObserver() {
		var verticalBars = document.querySelectorAll('.skshco-share-bar--vertical.skshco-is-vertical:not(.skshco-share-bar--inline)');
		var horizontalBars = document.querySelectorAll('.skshco-share-bar--horizontal.skshco-is-floating-bottom:not(.skshco-share-bar--inline)');

		if (!verticalBars.length && !horizontalBars.length) {
			return;
		}

		var boundarySelectors = [
			'footer',
			'#colophon',
			'.site-footer',
			'#footer',
			'.td-footer-wrapper',
			'.td-sub-footer-wrap',
			'.footer-wrap',
			'.wp-block-template-part-footer',
			'[role="contentinfo"]',
			'.entry-footer',
			'.comments-area',
			'#comments',
			'.td-post-sharing-bottom',
			'.td-post-next-prev',
			'.single-footer-meta'
		];

		function checkCollision() {
			var winHeight = window.innerHeight || document.documentElement.clientHeight;
			var docHeight = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
			var scrollY = window.pageYOffset || document.documentElement.scrollTop;
			var distToDocBottom = docHeight - (scrollY + winHeight);

			var minBoundaryTop = Infinity;
			for (var i = 0; i < boundarySelectors.length; i++) {
				var els = document.querySelectorAll(boundarySelectors[i]);
				for (var j = 0; j < els.length; j++) {
					var el = els[j];
					if (el && el.offsetHeight > 20) {
						var rect = el.getBoundingClientRect();
						// Track boundaries above the viewport too. Requiring rect.top > 0
						// ignored the footer once it had been scrolled past, which made the
						// bar pop back in after the content had ended.
						if (rect.top < minBoundaryTop) {
							minBoundaryTop = rect.top;
						}
					}
				}
			}

			// Mobile / Bottom Bar: Slide down cleanly when boundary or document end is reached
			if (horizontalBars.length) {
				var hideHorizontal = (minBoundaryTop < (winHeight - 10)) || (distToDocBottom < 60);
				for (var h = 0; h < horizontalBars.length; h++) {
					if (hideHorizontal) {
						horizontalBars[h].classList.add('skshco-docked-hidden');
					} else {
						horizontalBars[h].classList.remove('skshco-docked-hidden');
					}
				}
			}

			// Desktop Vertical Bar: When boundary approaches vertical center or document bottom is near
			if (verticalBars.length) {
				var vertThreshold = winHeight * 0.55;
				var hideVertical = (minBoundaryTop < vertThreshold) || (distToDocBottom < 100);
				for (var v = 0; v < verticalBars.length; v++) {
					if (hideVertical) {
						verticalBars[v].classList.add('skshco-docked-hidden');
					} else {
						verticalBars[v].classList.remove('skshco-docked-hidden');
					}
				}
			}
		}

		// rAF-throttled: the previous handler ran 15 querySelectorAll passes on
		// every scroll event, which caused visible jank on long articles.
		var ticking = false;
		function onScrollOrResize() {
			if (ticking) {
				return;
			}
			ticking = true;
			window.requestAnimationFrame(function () {
				ticking = false;
				checkCollision();
			});
		}

		window.addEventListener('scroll', onScrollOrResize, { passive: true });
		window.addEventListener('resize', onScrollOrResize, { passive: true });
		checkCollision();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initCollisionObserver);
	} else {
		initCollisionObserver();
	}
})();
