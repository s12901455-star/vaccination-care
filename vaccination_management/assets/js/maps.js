/**
 * VaxCare — Free Location Picker (OpenStreetMap + Leaflet)
 * No Google API key required.
 * Search: Photon (komoot) autocomplete with dropdown
 * Reverse: Nominatim
 * Click / drag pin + current location
 */
(function () {
  'use strict';

  var DEFAULT_CENTER = [24.8607, 67.0011]; // Karachi
  var DEFAULT_ZOOM = 13;

  function qs(sel, root) { return (root || document).querySelector(sel); }
  function qsa(sel, root) { return Array.from((root || document).querySelectorAll(sel)); }

  function loadLeaflet() {
    return new Promise(function (resolve, reject) {
      if (window.L) { resolve(window.L); return; }
      if (!document.querySelector('link[data-vaxcare-leaflet]')) {
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        link.crossOrigin = '';
        link.dataset.vaxcareLeaflet = '1';
        document.head.appendChild(link);
      }
      var existing = document.querySelector('script[data-vaxcare-leaflet]');
      if (existing) {
        existing.addEventListener('load', function () { resolve(window.L); });
        existing.addEventListener('error', function () { reject(new Error('LEAFLET_FAIL')); });
        return;
      }
      var s = document.createElement('script');
      s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
      s.crossOrigin = '';
      s.dataset.vaxcareLeaflet = '1';
      s.onload = function () { resolve(window.L); };
      s.onerror = function () { reject(new Error('LEAFLET_FAIL')); };
      document.head.appendChild(s);
    });
  }

  /** Photon autocomplete (free, good for search-as-you-type) */
  function searchPhoton(query) {
    var url = 'https://photon.komoot.io/api/?q=' + encodeURIComponent(query) +
      '&limit=7&lang=en&lat=24.86&lon=67.00'; // bias toward Karachi
    return fetch(url).then(function (r) {
      if (!r.ok) throw new Error('search fail');
      return r.json();
    }).then(function (data) {
      return (data.features || []).map(function (f) {
        var p = f.properties || {};
        var c = f.geometry && f.geometry.coordinates; // [lng, lat]
        var parts = [p.name, p.street, p.suburb, p.city, p.state, p.country].filter(Boolean);
        // unique-ish label
        var label = parts.filter(function (v, i, a) { return a.indexOf(v) === i; }).join(', ');
        return {
          label: label || p.name || 'Unknown',
          address: label || p.name || '',
          city: p.city || p.town || p.village || p.county || '',
          area: p.suburb || p.district || p.name || '',
          lat: c ? c[1] : null,
          lng: c ? c[0] : null
        };
      }).filter(function (x) { return x.lat != null && x.lng != null; });
    });
  }

  /** Nominatim reverse geocode */
  function reverseGeocode(lat, lng) {
    var url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' +
      encodeURIComponent(lat) + '&lon=' + encodeURIComponent(lng) +
      '&addressdetails=1&accept-language=en';
    return fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); });
  }

  function parseNominatim(data) {
    var addr = (data && data.address) ? data.address : {};
    var city = addr.city || addr.town || addr.village || addr.municipality || addr.county || '';
    var area = addr.suburb || addr.neighbourhood || addr.quarter || addr.residential ||
               addr.city_district || addr.district || '';
    var road = addr.road || addr.pedestrian || addr.street || '';
    return {
      address: (data && data.display_name) || '',
      city: city,
      area: area || road,
      lat: data.lat ? parseFloat(data.lat) : null,
      lng: data.lon ? parseFloat(data.lon) : null
    };
  }

  function ensureDropdownStyles() {
    if (document.getElementById('vaxcare-map-search-css')) return;
    var style = document.createElement('style');
    style.id = 'vaxcare-map-search-css';
    style.textContent = [
      '.map-search-wrap { position: relative; flex: 1; min-width: 0; }',
      '.map-search-dropdown {',
      '  position: absolute; left: 0; right: 0; top: calc(100% + 4px); z-index: 1000;',
      '  background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;',
      '  box-shadow: 0 10px 30px rgba(16,28,52,.15); max-height: 260px; overflow-y: auto;',
      '  display: none;',
      '}',
      '.map-search-dropdown.show { display: block; }',
      '.map-search-item {',
      '  padding: 0.65rem 0.9rem; cursor: pointer; font-size: 0.875rem;',
      '  border-bottom: 1px solid #f1f5f9; color: #18243A; line-height: 1.35;',
      '}',
      '.map-search-item:last-child { border-bottom: none; }',
      '.map-search-item:hover, .map-search-item.active { background: #E7F2FF; }',
      '.map-search-empty, .map-search-loading {',
      '  padding: 0.75rem 0.9rem; font-size: 0.85rem; color: #718096;',
      '}',
      ':root[data-theme="dark"] .map-search-dropdown { background: #121C30; border-color: #1E2A42; }',
      ':root[data-theme="dark"] .map-search-item { color: #E8EEF8; border-bottom-color: #1E2A42; }',
      ':root[data-theme="dark"] .map-search-item:hover, :root[data-theme="dark"] .map-search-item.active { background: #1A2740; }'
    ].join('\n');
    document.head.appendChild(style);
  }

  function initPicker(container) {
    var mapEl = qs('.map-canvas', container);
    var searchInput = qs('.map-search-input', container);
    var previewEl = qs('.location-preview', container);
    var previewAddress = qs('.preview-address', container);
    var btnCurrent = qs('.btn-current-location', container);
    var btnConfirm = qs('.btn-confirm-location', container);
    var fallback = qs('.map-fallback-notice', container);

    var form = container.closest('form') || document;
    var fieldAddress = form.querySelector('[name="address"]');
    var fieldCity = form.querySelector('[name="city"]');
    var fieldLocation = form.querySelector('[name="location"]');

    var map, marker;
    var selected = { lat: null, lng: null, address: '', city: '', area: '' };
    var searchTimer = null;
    var activeIndex = -1;
    var currentResults = [];

    ensureDropdownStyles();

    // Wrap search input for dropdown
    var dropdown = null;
    if (searchInput) {
      var wrap = document.createElement('div');
      wrap.className = 'map-search-wrap';
      searchInput.parentNode.insertBefore(wrap, searchInput);
      wrap.appendChild(searchInput);
      dropdown = document.createElement('div');
      dropdown.className = 'map-search-dropdown';
      wrap.appendChild(dropdown);
    }

    function showFallback(msg) {
      if (fallback) {
        fallback.style.display = 'block';
        fallback.textContent = msg || 'Map could not load. Please enter the hospital address manually.';
      }
      if (mapEl) mapEl.style.display = 'none';
      var bar = qs('.map-search-bar', container);
      if (bar) bar.style.display = 'none';
    }

    function updatePreview() {
      if (!previewEl) return;
      if (selected.address) {
        previewEl.style.display = 'block';
        if (previewAddress) previewAddress.textContent = selected.address;
      } else {
        previewEl.style.display = 'none';
      }
    }

    function fillFormFields() {
      if (fieldAddress && selected.address) fieldAddress.value = selected.address;
      if (fieldCity && selected.city) fieldCity.value = selected.city;
      if (fieldLocation && selected.area) fieldLocation.value = selected.area;
    }

    function setFromResult(result) {
      selected.address = result.address || '';
      selected.city = result.city || '';
      selected.area = result.area || '';
      selected.lat = result.lat;
      selected.lng = result.lng;
      updatePreview();
      fillFormFields();
    }

    function placeMarker(lat, lng, doReverse) {
      if (!map) return;
      var latlng = [lat, lng];
      if (!marker) {
        marker = L.marker(latlng, { draggable: true }).addTo(map);
        marker.on('dragend', function () {
          var p = marker.getLatLng();
          reverseGeocode(p.lat, p.lng).then(function (data) {
            setFromResult(parseNominatim(data));
          }).catch(function () {});
        });
      } else {
        marker.setLatLng(latlng);
      }
      map.setView(latlng, Math.max(map.getZoom(), 15));
      if (doReverse !== false) {
        reverseGeocode(lat, lng).then(function (data) {
          setFromResult(parseNominatim(data));
        }).catch(function () {});
      }
    }

    function hideDropdown() {
      if (dropdown) dropdown.classList.remove('show');
      activeIndex = -1;
    }

    function renderDropdown(results, loading) {
      if (!dropdown) return;
      dropdown.innerHTML = '';
      if (loading) {
        dropdown.innerHTML = '<div class="map-search-loading"><i class="fas fa-spinner fa-spin me-1"></i> Searching…</div>';
        dropdown.classList.add('show');
        return;
      }
      if (!results || !results.length) {
        dropdown.innerHTML = '<div class="map-search-empty">No places found. Try another name.</div>';
        dropdown.classList.add('show');
        return;
      }
      currentResults = results;
      results.forEach(function (r, i) {
        var item = document.createElement('div');
        item.className = 'map-search-item';
        item.textContent = r.label;
        item.addEventListener('mousedown', function (e) {
          e.preventDefault(); // keep focus
          selectResult(r);
        });
        dropdown.appendChild(item);
      });
      dropdown.classList.add('show');
      activeIndex = -1;
    }

    function selectResult(r) {
      hideDropdown();
      if (searchInput) searchInput.value = r.label;
      placeMarker(r.lat, r.lng, false);
      setFromResult(r);
      // refine address via reverse
      reverseGeocode(r.lat, r.lng).then(function (data) {
        var parsed = parseNominatim(data);
        if (parsed.address) setFromResult(parsed);
      }).catch(function () {});
    }

    function doSearch(query) {
      if (!query || query.length < 2) {
        hideDropdown();
        return;
      }
      renderDropdown([], true);
      searchPhoton(query).then(function (results) {
        renderDropdown(results, false);
      }).catch(function () {
        if (dropdown) {
          dropdown.innerHTML = '<div class="map-search-empty">Search failed. Check internet and try again.</div>';
          dropdown.classList.add('show');
        }
      });
    }

    loadLeaflet().then(function (L) {
      if (fallback) fallback.style.display = 'none';
      if (mapEl) mapEl.style.display = 'block';

      map = L.map(mapEl, {
        center: DEFAULT_CENTER,
        zoom: DEFAULT_ZOOM,
        scrollWheelZoom: true
      });

      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
      }).addTo(map);

      setTimeout(function () { map.invalidateSize(); }, 250);

      map.on('click', function (e) {
        placeMarker(e.latlng.lat, e.latlng.lng, true);
      });

      // Pre-fill from existing address
      if (fieldAddress && fieldAddress.value.trim()) {
        var q = fieldAddress.value.trim();
        if (fieldCity && fieldCity.value) q += ', ' + fieldCity.value;
        searchPhoton(q).then(function (results) {
          if (results && results[0]) {
            placeMarker(results[0].lat, results[0].lng, false);
            setFromResult(results[0]);
          }
        }).catch(function () {});
      }

      if (searchInput) {
        searchInput.setAttribute('autocomplete', 'off');
        searchInput.setAttribute('placeholder', 'Search hospital, area, street…');

        searchInput.addEventListener('input', function () {
          clearTimeout(searchTimer);
          var q = searchInput.value.trim();
          searchTimer = setTimeout(function () { doSearch(q); }, 350);
        });

        searchInput.addEventListener('keydown', function (e) {
          var items = dropdown ? dropdown.querySelectorAll('.map-search-item') : [];
          if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!items.length) return;
            activeIndex = Math.min(activeIndex + 1, items.length - 1);
            items.forEach(function (el, i) { el.classList.toggle('active', i === activeIndex); });
            items[activeIndex].scrollIntoView({ block: 'nearest' });
          } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (!items.length) return;
            activeIndex = Math.max(activeIndex - 1, 0);
            items.forEach(function (el, i) { el.classList.toggle('active', i === activeIndex); });
            items[activeIndex].scrollIntoView({ block: 'nearest' });
          } else if (e.key === 'Enter') {
            e.preventDefault();
            if (activeIndex >= 0 && currentResults[activeIndex]) {
              selectResult(currentResults[activeIndex]);
            } else {
              clearTimeout(searchTimer);
              doSearch(searchInput.value.trim());
            }
          } else if (e.key === 'Escape') {
            hideDropdown();
          }
        });

        searchInput.addEventListener('blur', function () {
          setTimeout(hideDropdown, 180);
        });

        searchInput.addEventListener('focus', function () {
          if (currentResults.length) dropdown.classList.add('show');
        });
      }

      if (btnCurrent) {
        btnCurrent.addEventListener('click', function () {
          if (!navigator.geolocation) {
            alert('Geolocation is not supported by your browser.');
            return;
          }
          btnCurrent.disabled = true;
          var oldHtml = btnCurrent.innerHTML;
          btnCurrent.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
          navigator.geolocation.getCurrentPosition(
            function (pos) {
              placeMarker(pos.coords.latitude, pos.coords.longitude, true);
              btnCurrent.disabled = false;
              btnCurrent.innerHTML = oldHtml;
            },
            function () {
              alert('Unable to get your location. Allow permission or search manually.');
              btnCurrent.disabled = false;
              btnCurrent.innerHTML = oldHtml;
            },
            { enableHighAccuracy: true, timeout: 12000 }
          );
        });
      }

      if (btnConfirm) {
        btnConfirm.addEventListener('click', function () {
          fillFormFields();
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              icon: 'success',
              title: 'Location confirmed',
              text: selected.address || 'Address fields have been updated.',
              timer: 1800,
              showConfirmButton: false
            });
          } else {
            alert('Location confirmed.');
          }
        });
      }
    }).catch(function () {
      showFallback('Map library failed to load. Please enter the hospital address manually.');
    });
  }

  function boot() {
    qsa('[data-vaxcare-map-picker]').forEach(initPicker);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  window.VaxCareMaps = { initPicker: initPicker };
})();
