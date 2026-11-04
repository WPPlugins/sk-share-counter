(function () {
	'use strict';

	if (typeof skshcoTracking === 'undefined' || !skshcoTracking.postId) {
		return;
	}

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

	function updateAllCounts(n, formatted) {
		var label = formatted || formatCount(n);
		document.querySelectorAll('.skshco-share-count__value').forEach(function (el) {
			el.textContent = label;
		});
		document.querySelectorAll('.skshco-share-bar').forEach(function (bar) {
			bar.setAttribute('data-share-total', String(n));
		});
	}

	// Automatically record view asynchronously on page load if not tracked today
	(function recordView() {
		var postId = skshcoTracking.postId;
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
			return;
		}

		try {
			localStorage.setItem(storageKey, String(now));
		} catch (e) {}

		var body = 'action=skshco_record_view&post_id=' +
			encodeURIComponent(String(postId)) +
			'&nonce=' +
			encodeURIComponent(skshcoTracking.nonce);

		fetch(skshcoTracking.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body,
			keepalive: true,
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data && typeof res.data.count !== 'undefined') {
					updateAllCounts(res.data.count, res.data.formattedCount);
				}
			})
			.catch(function () {});
	})();

	function optimisticIncrement() {
		var firstBar = document.querySelector('.skshco-share-bar');
		var current = firstBar ? Number(firstBar.getAttribute('data-share-total')) || 0 : 0;
		updateAllCounts(current + 1);
	}

	function requestBody(network) {
		return (
			'action=skshco_record_share&post_id=' +
			encodeURIComponent(String(skshcoTracking.postId)) +
			'&nonce=' +
			encodeURIComponent(skshcoTracking.nonce) +
			'&network=' +
			encodeURIComponent(network)
		);
	}

	function sendRecord(network, expectResponse) {
		var body = requestBody(network);

		if (!expectResponse && navigator.sendBeacon) {
			var data = new Blob([body], {
				type: 'application/x-www-form-urlencoded; charset=UTF-8',
			});
			if (navigator.sendBeacon(skshcoTracking.ajaxUrl, data)) {
				optimisticIncrement();
				return;
			}
		}

		fetch(skshcoTracking.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: body,
			keepalive: true,
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (data) {
				if (data && data.success && data.data && typeof data.data.count !== 'undefined') {
					updateAllCounts(data.data.count, data.data.formattedCount);
				} else if (!expectResponse) {
					optimisticIncrement();
				}
			})
			.catch(function () {
				if (!expectResponse) {
					optimisticIncrement();
				}
			});
	}

	var recordedLinks = typeof WeakSet !== 'undefined' ? new WeakSet() : null;

	function handleShareIntent(e, expectResponse) {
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

		sendRecord(network, expectResponse);
	}

	document.addEventListener(
		'pointerdown',
		function (e) {
			handleShareIntent(e, false);
		},
		true
	);

	document.addEventListener(
		'touchstart',
		function (e) {
			handleShareIntent(e, false);
		},
		true
	);

	document.addEventListener(
		'click',
		function (e) {
			handleShareIntent(e, true);
		},
		true
	);
})();
