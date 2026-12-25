/**
 * Единые оверлей-скроллбары админки (порт KiberOne/src/shared/lib/overlayScrollbars.js).
 *
 * Нативная полоса прокрутки полностью скрыта (см. css/myStyle.css), а поверх
 * контента рисуются абсолютные треки без кнопок-стрелок: бегунок виден при
 * наведении на контейнер и перетаскивается мышью. Отступы layout не занимают.
 * Треки кладутся внутрь скролл-контейнера и прижаты к его видимому краю.
 *
 * Отличия от фронтенд-версии: здесь нет сборки, поэтому файл — самозапускающийся
 * скрипт, и треки навешиваются на все прокручиваемые контейнеры, а не на класс
 * `.scrollbar`. Логика геометрии, перетаскивания и видимости синхронизирована.
 */
(function () {
    'use strict';

    var ATTACH_FLAG = '__kiberOverlayScrollbar';
    var SKIP_SELECTOR = '.scrollbar--hidden, input, select, textarea, button, [contenteditable]';
    var TRACK_SIZE = 6;
    var EDGE_INSET = 0;
    var MIN_THUMB = 40;
    // Бегунок не должен становиться «мизерным» на длинных списках:
    // не меньше этой доли трека и не меньше MIN_THUMB пикселей.
    var MIN_THUMB_RATIO = 0.12;

    var entries = new Map();
    var observer = null;
    var windowBound = false;
    var scanFrame = null;

    var isScrollable = function (el, axis) {
        var style = getComputedStyle(el);
        var overflow = axis === 'y' ? style.overflowY : style.overflowX;
        if (!/(auto|scroll)/.test(overflow)) return false;
        return axis === 'y'
            ? el.scrollHeight > el.clientHeight + 1
            : el.scrollWidth > el.clientWidth + 1;
    };

    var setVisibility = function (entry) {
        // Полосу нельзя гасить, пока курсор на бегунке: во время перетаскивания
        // указатель захвачен бегунком, и el может получить mouseleave.
        // Видимость = контейнер || трек || drag.
        var visible = entry.hovering || entry.hoveringTrack || entry.dragging;
        entry.tracks.forEach(function (track) {
            track.classList.toggle('overlay-scrollbar--visible', visible);
        });
    };

    // Треки живут внутри скролл-контейнера, поэтому их координаты заданы в системе
    // координат контента (containing block = padding box контейнера): чтобы полоса
    // оставалась прижатой к видимому краю, к смещению прибавляется текущий скролл.
    var syncGeometry = function (entry, axis) {
        var track = axis === 'y' ? entry.trackY : entry.trackX;
        var thumb = axis === 'y' ? entry.thumbY : entry.thumbX;
        var el = entry.el;
        if (!track || !thumb || !track.isConnected || !el.isConnected) return;

        if (axis === 'y') {
            var trackHeight = Math.max(0, el.clientHeight - EDGE_INSET * 2);
            track.style.top = (el.scrollTop + EDGE_INSET) + 'px';
            track.style.left = (el.scrollLeft + el.clientWidth - TRACK_SIZE - EDGE_INSET) + 'px';
            track.style.height = trackHeight + 'px';

            var ratioY = Math.max(el.clientHeight / Math.max(1, el.scrollHeight), MIN_THUMB_RATIO);
            var thumbHeight = Math.max(MIN_THUMB, trackHeight * ratioY);
            thumb.style.height = thumbHeight + 'px';
            entry.geomY = { trackHeight: trackHeight, thumbHeight: thumbHeight };
        } else {
            var trackWidth = Math.max(0, el.clientWidth - EDGE_INSET * 2);
            track.style.left = (el.scrollLeft + EDGE_INSET) + 'px';
            track.style.top = (el.scrollTop + el.clientHeight - TRACK_SIZE - EDGE_INSET) + 'px';
            track.style.width = trackWidth + 'px';

            var ratioX = Math.max(el.clientWidth / Math.max(1, el.scrollWidth), MIN_THUMB_RATIO);
            var thumbWidth = Math.max(MIN_THUMB, trackWidth * ratioX);
            thumb.style.width = thumbWidth + 'px';
            entry.geomX = { trackWidth: trackWidth, thumbWidth: thumbWidth };
        }
    };

    var placeThumb = function (entry, axis) {
        var thumb = axis === 'y' ? entry.thumbY : entry.thumbX;
        var geom = axis === 'y' ? entry.geomY : entry.geomX;
        var el = entry.el;
        if (!thumb || !geom) return;

        if (axis === 'y') {
            var progressY = el.scrollTop / Math.max(1, el.scrollHeight - el.clientHeight);
            thumb.style.top = Math.max(0, Math.min(1, progressY)) * (geom.trackHeight - geom.thumbHeight) + 'px';
        } else {
            var progressX = el.scrollLeft / Math.max(1, el.scrollWidth - el.clientWidth);
            thumb.style.left = Math.max(0, Math.min(1, progressX)) * (geom.trackWidth - geom.thumbWidth) + 'px';
        }
    };

    var syncAll = function (entry) {
        syncGeometry(entry, 'y');
        placeThumb(entry, 'y');
        syncGeometry(entry, 'x');
        placeThumb(entry, 'x');
    };

    var syncScroll = function (entry) {
        // При прокрутке трек должен следовать за видимым краем контейнера,
        // поэтому синхронизируем геометрию, а не только положение бегунка.
        syncGeometry(entry, 'y');
        placeThumb(entry, 'y');
        syncGeometry(entry, 'x');
        placeThumb(entry, 'x');
    };

    var recomputeAll = function () {
        entries.forEach(syncAll);
    };

    var bindThumbDrag = function (entry, thumb, axis) {
        thumb.addEventListener('pointerdown', function (event) {
            event.preventDefault();
            if (thumb.setPointerCapture) thumb.setPointerCapture(event.pointerId);
            entry.dragging = true;
            setVisibility(entry);

            var track = axis === 'y' ? entry.trackY : entry.trackX;
            var trackRect = track.getBoundingClientRect();
            var thumbRect = thumb.getBoundingClientRect();
            var thumbTravel = (axis === 'y' ? trackRect.height - thumbRect.height : trackRect.width - thumbRect.width);
            var scrollTravel = axis === 'y'
                ? entry.el.scrollHeight - entry.el.clientHeight
                : entry.el.scrollWidth - entry.el.clientWidth;
            var start = axis === 'y' ? event.clientY : event.clientX;
            var startScroll = axis === 'y' ? entry.el.scrollTop : entry.el.scrollLeft;

            var move = function (moveEvent) {
                var delta = (axis === 'y' ? moveEvent.clientY : moveEvent.clientX) - start;
                var ratio = delta / Math.max(1, thumbTravel);
                if (axis === 'y') entry.el.scrollTop = startScroll + ratio * scrollTravel;
                else entry.el.scrollLeft = startScroll + ratio * scrollTravel;
            };

            var up = function () {
                thumb.removeEventListener('pointermove', move);
                thumb.removeEventListener('pointerup', up);
                thumb.removeEventListener('pointercancel', up);
                entry.dragging = false;
                setVisibility(entry);
            };

            thumb.addEventListener('pointermove', move);
            thumb.addEventListener('pointerup', up);
            thumb.addEventListener('pointercancel', up);
        });
    };

    var detach = function (el) {
        var entry = entries.get(el);
        if (!entry) return;
        entries.delete(el);
        // Флаг снимаем: если контейнер вернётся в DOM (keep-alive, v-if),
        // attach() снова навесит оверлей, а не пропустит элемент навсегда.
        delete el[ATTACH_FLAG];
        entry.tracks.forEach(function (track) { track.remove(); });
        // Возвращаем исходное позиционирование контейнера.
        el.style.position = entry.restoredPosition;
        el.removeEventListener('scroll', entry.onScroll);
        el.removeEventListener('mouseenter', entry.onEnter);
        el.removeEventListener('mouseleave', entry.onLeave);
        if (entry.resizeObserver) entry.resizeObserver.disconnect();
    };

    var attach = function (el) {
        if (!el || el.nodeType !== 1) return;
        if (el[ATTACH_FLAG]) return;
        if (el.matches(SKIP_SELECTOR) || el.closest(SKIP_SELECTOR)) return;
        if (!el.parentElement) return;

        var vertical = isScrollable(el, 'y');
        var horizontal = isScrollable(el, 'x');
        if (!vertical && !horizontal) return;

        el[ATTACH_FLAG] = true;
        var entry = { el: el, tracks: [], hovering: false, hoveringTrack: false, dragging: false };
        entries.set(el, entry);

        // Трек позиционируется абсолютно, поэтому контейнер обязан быть
        // containing block для своих детей: статичный контейнер превращаем
        // в relative и запоминаем исходное inline-значение для detach().
        entry.restoredPosition = el.style.position;
        if (getComputedStyle(el).position === 'static') el.style.position = 'relative';

        var makeTrack = function (axis) {
            var track = document.createElement('div');
            track.className = 'overlay-scrollbar overlay-scrollbar--' + axis;
            track.addEventListener('mouseenter', function () {
                entry.hoveringTrack = true;
                setVisibility(entry);
            });
            track.addEventListener('mouseleave', function () {
                entry.hoveringTrack = false;
                setVisibility(entry);
            });
            var thumb = document.createElement('div');
            thumb.className = 'overlay-scrollbar__thumb';
            track.appendChild(thumb);
            el.appendChild(track);
            entry.tracks.push(track);
            bindThumbDrag(entry, thumb, axis);
            if (axis === 'y') {
                entry.trackY = track;
                entry.thumbY = thumb;
            } else {
                entry.trackX = track;
                entry.thumbX = thumb;
            }
        };

        if (vertical) makeTrack('y');
        if (horizontal) makeTrack('x');

        entry.onScroll = function () { syncScroll(entry); };
        entry.onEnter = function () {
            entry.hovering = true;
            setVisibility(entry);
        };
        entry.onLeave = function () {
            entry.hovering = false;
            setVisibility(entry);
        };
        el.addEventListener('scroll', entry.onScroll, { passive: true });
        el.addEventListener('mouseenter', entry.onEnter);
        el.addEventListener('mouseleave', entry.onLeave);

        entry.resizeObserver = new ResizeObserver(function () {
            if (!isScrollable(el, 'y') && entry.trackY) {
                var staleY = entry.trackY;
                staleY.remove();
                entry.trackY = entry.thumbY = null;
                entry.tracks = entry.tracks.filter(function (track) { return track !== staleY; });
            }
            if (!isScrollable(el, 'x') && entry.trackX) {
                var staleX = entry.trackX;
                staleX.remove();
                entry.trackX = entry.thumbX = null;
                entry.tracks = entry.tracks.filter(function (track) { return track !== staleX; });
            }
            syncAll(entry);
        });
        entry.resizeObserver.observe(el);

        syncAll(entry);
    };

    // Треки навешиваются на все прокручиваемые контейнеры страницы.
    var scan = function (root) {
        var scope = root && root.nodeType === 1 ? root : document;
        if (!scope.querySelectorAll) return;
        scope.querySelectorAll('*').forEach(attach);
    };

    var cleanupDetached = function () {
        for (var key of Array.from(entries.keys())) {
            if (!key.isConnected) detach(key);
        }
    };

    var scheduleScan = function () {
        if (scanFrame !== null) return;
        scanFrame = requestAnimationFrame(function () {
            scanFrame = null;
            scan(document);
        });
    };

    var initOverlayScrollbars = function () {
        if (observer) return;

        if (!windowBound) {
            windowBound = true;
            // Геометрия треков зависит только от размера контейнера, а не от
            // прокрутки страницы: пересчёт по resize, не по scroll.
            window.addEventListener('resize', recomputeAll);
        }

        observer = new MutationObserver(function (mutations) {
            var touched = false;
            for (var i = 0; i < mutations.length; i += 1) {
                var mutation = mutations[i];
                var target = mutation.target && mutation.target.nodeType === 1 ? mutation.target : null;
                if (target) attach(target);
                for (var j = 0; j < mutation.addedNodes.length; j += 1) {
                    var node = mutation.addedNodes[j];
                    if (node.nodeType !== 1) continue;
                    touched = true;
                    attach(node);
                    scan(node);
                }
            }
            cleanupDetached();
            if (!touched) recomputeAll();
        });
        observer.observe(document.body, { childList: true, subtree: true });

        scan(document);
        cleanupDetached();
        scheduleScan();
    };

    window.KiberOverlayScrollbars = { init: initOverlayScrollbars, recompute: recomputeAll };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initOverlayScrollbars);
    } else {
        initOverlayScrollbars();
    }
})();