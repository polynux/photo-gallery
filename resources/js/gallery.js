const byId = (id) => document.getElementById(id);
const all = (selector, root = document) => Array.from(root.querySelectorAll(selector));

function readGalleryState() {
    const script = document.querySelector('script[data-gallery-state]');

    if (! script) {
        return null;
    }

    try {
        return JSON.parse(script.textContent);
    } catch {
        return null;
    }
}

export function initGalleryPage() {
    const state = readGalleryState();

    initSectionTabs();

    if (! state) {
        return;
    }

    const photos = state.sections.flatMap((section) => section.photos.map((photo) => ({
        ...photo,
        sectionId: section.id,
        sectionName: state.sections.length > 1 ? section.name : '',
    })));

    if (photos.length === 0) {
        return;
    }

    initLazyLoading(state.lazyRootMargin);
    initUnknownRatios(photos);

    const selection = createSelection(photos);
    const viewer = initViewer(photos, selection);

    initGrid(photos, selection, viewer);
    initSelectionBar(photos, selection);
    initReview(photos, selection, viewer);
    initSelectionDownload(selection);

    selection.notify();
}

function initSectionTabs() {
    const links = all('.section-tabs a');

    if (links.length === 0) {
        return;
    }

    const list = document.querySelector('.section-tabs ul');
    const sections = links.map((link) => document.querySelector(link.hash));
    let current = null;

    const update = () => {
        const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;
        const reached = sections.findLastIndex((section) => section.getBoundingClientRect().top < 160);
        const next = links[atBottom ? links.length - 1 : Math.max(reached, 0)];

        if (next === current) {
            return;
        }

        current?.removeAttribute('aria-current');
        next.setAttribute('aria-current', 'true');
        list.scrollTo({ left: next.offsetLeft - (list.clientWidth - next.offsetWidth) / 2 });
        current = next;
    };

    window.addEventListener('scroll', update, { passive: true });
    update();
}

function initLazyLoading(lazyRootMargin) {
    const isLoaded = (img) => img.complete && img.naturalWidth > 0;
    const setSpinner = (img, visible) => img.parentElement.querySelector('.js-lazy-spinner').classList.toggle('is-visible', visible);

    const observer = new IntersectionObserver((entries) => {
        entries.filter((entry) => entry.isIntersecting).forEach(({ target: img }) => {
            observer.unobserve(img);
            img.src = img.dataset.src;
            delete img.dataset.src;
            setSpinner(img, ! isLoaded(img));
        });
    }, { rootMargin: `${lazyRootMargin ?? 800}px` });

    all('img.js-lazy-img[data-src]').forEach((img) => {
        img.addEventListener('load', () => setSpinner(img, false));
        img.addEventListener('error', () => setSpinner(img, false));
        observer.observe(img);
    });
}

/**
 * Photos without stored dimensions are laid out at 3:2: use their real ratio once the thumbnail is there.
 */
function initUnknownRatios(photos) {
    all('.photo img:not([width])').forEach((img) => {
        const tile = img.closest('.photo');
        const photo = photos.find(({ id }) => id === Number(tile.dataset.photoId));
        const correct = () => {
            photo.ratio = img.naturalWidth / img.naturalHeight;
            tile.style.setProperty('--ratio', photo.ratio);
        };

        if (img.complete && img.naturalWidth > 0) {
            correct();
        } else {
            img.addEventListener('load', correct, { once: true });
        }
    });
}

/**
 * Ids of the selected photos. Every part of the page redraws itself through onChange().
 */
function createSelection(photos) {
    const ids = new Set();
    const listeners = [];
    const notify = () => listeners.forEach((listener) => listener());

    return {
        notify,
        onChange: (listener) => listeners.push(listener),
        has: (id) => ids.has(id),
        count: () => ids.size,
        photos: () => photos.filter((photo) => ids.has(photo.id)),
        set(changedIds, selected) {
            changedIds.forEach((id) => (selected ? ids.add(id) : ids.delete(id)));
            notify();
        },
        toggle(id) {
            this.set([id], ! ids.has(id));
        },
    };
}

function initGrid(photos, selection, viewer) {
    const tiles = all('.photo').map((tile) => ({
        id: Number(tile.dataset.photoId),
        element: tile,
        check: tile.querySelector('[data-select-photo]'),
    }));
    const sectionButtons = all('[data-select-section]').map((button) => ({
        element: button,
        label: button.querySelector('[data-label]'),
        ids: photos.filter((photo) => photo.sectionId === Number(button.dataset.selectSection)).map((photo) => photo.id),
    }));
    const isWhole = (ids) => ids.every((id) => selection.has(id));

    tiles.forEach(({ id, element, check }) => {
        element.querySelector('[data-open-photo]').addEventListener('click', () => viewer.open(id));
        check.addEventListener('click', () => selection.toggle(id));
    });

    sectionButtons.forEach(({ element, ids }) => {
        element.addEventListener('click', () => selection.set(ids, ! isWhole(ids)));
    });

    byId('slideshow-btn').addEventListener('click', () => viewer.open(photos[0].id));

    selection.onChange(() => {
        tiles.forEach(({ id, element, check }) => {
            element.classList.toggle('is-selected', selection.has(id));
            check.setAttribute('aria-pressed', String(selection.has(id)));
        });
        sectionButtons.forEach(({ label, ids }) => {
            label.textContent = isWhole(ids) ? 'Désélectionner' : 'Sélectionner';
        });
    });
}

function initSelectionBar(photos, selection) {
    const ids = photos.map((photo) => photo.id);

    byId('select-all-btn').addEventListener('click', () => selection.set(ids, true));
    byId('deselect-all-btn').addEventListener('click', () => selection.set(ids, false));

    selection.onChange(() => {
        const count = selection.count();
        const plural = count > 1 ? 's' : '';

        document.body.classList.toggle('has-selection', count > 0);
        byId('selection-bar').inert = count === 0;
        all('[data-selection-count]').forEach((element) => {
            element.textContent = `${count} photo${plural}`;
        });
        all('[data-selection-word]').forEach((element) => {
            element.textContent = ` sélectionnée${plural}`;
        });
    });
}

function initViewer(photos, selection) {
    const dialog = byId('viewer');
    const image = byId('viewer-image');
    const stage = byId('viewer-stage');
    const strip = byId('viewer-strip');
    const selectButton = byId('viewer-select');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let shown = photos; // The whole gallery, or only the selection when opened from the review.
    let index = 0;

    function drawSelection() {
        const selected = selection.has(shown[index].id);

        selectButton.setAttribute('aria-pressed', String(selected));
        byId('viewer-select-label').textContent = selected ? 'Sélectionnée' : 'Sélectionner';

        Array.from(strip.children).forEach((thumbnail, position) => {
            const photo = shown[position];

            thumbnail.classList.toggle('is-selected', selection.has(photo.id));
            thumbnail.setAttribute('aria-label', `Photo ${position + 1} : ${photo.alt}${selection.has(photo.id) ? ', sélectionnée' : ''}`);
        });
    }

    function buildStrip() {
        strip.replaceChildren(...shown.map((photo, position) => {
            const thumbnail = document.createElement('button');
            const img = new Image();

            thumbnail.type = 'button';
            thumbnail.style.setProperty('--ratio', photo.ratio);
            thumbnail.classList.toggle('starts-section', position > 0 && photo.sectionId !== shown[position - 1].sectionId);
            thumbnail.addEventListener('click', () => show(position));
            img.loading = 'lazy';
            img.alt = '';
            img.src = photo.thumbnail;
            thumbnail.append(img);

            return thumbnail;
        }));
    }

    /** Only the current thumbnail can be reached with Tab: the arrow keys do the rest. */
    function drawStripPosition(smooth) {
        const hadFocus = strip.contains(document.activeElement);
        const active = strip.children[index];

        Array.from(strip.children).forEach((thumbnail) => {
            thumbnail.tabIndex = -1;
            thumbnail.removeAttribute('aria-current');
        });
        active.tabIndex = 0;
        active.setAttribute('aria-current', 'true');

        if (hadFocus) {
            active.focus({ preventScroll: true });
        }

        strip.scrollTo({
            left: active.offsetLeft - (strip.clientWidth - active.offsetWidth) / 2,
            behavior: smooth && ! reducedMotion ? 'smooth' : 'instant',
        });
    }

    function loadImage(photo, direction) {
        const loader = new Image();

        dialog.classList.add('is-loading');
        loader.onload = loader.onerror = () => {
            if (shown[index] !== photo) {
                return;
            }

            image.src = photo.src;
            image.alt = photo.alt;
            dialog.classList.remove('is-loading');

            if (direction !== 0 && ! reducedMotion) {
                image.animate(
                    [{ opacity: 0, transform: `translateX(${direction * 24}px)` }, { opacity: 1, transform: 'none' }],
                    { duration: 220, easing: 'cubic-bezier(.2, .7, .2, 1)' },
                );
            }
        };
        loader.src = photo.src;
    }

    function show(position, direction = 0, smooth = true) {
        index = (position + shown.length) % shown.length;

        const photo = shown[index];
        const place = [photo.sectionName, shown === photos ? '' : 'dans votre sélection'].filter(Boolean).join(', ');

        loadImage(photo, direction);
        byId('viewer-index').textContent = index + 1;
        byId('viewer-total').textContent = shown.length;
        byId('viewer-section').textContent = place;
        byId('viewer-caption').textContent = photo.alt;
        byId('viewer-download').href = photo.original;
        drawSelection();
        drawStripPosition(smooth);

        [1, -1].forEach((step) => {
            new Image().src = shown[(index + step + shown.length) % shown.length].src;
        });
    }

    const next = () => show(index + 1, 1);
    const previous = () => show(index - 1, -1);

    function initSwipe() {
        let start = null;

        stage.addEventListener('touchstart', (event) => {
            // Two fingers, or a photo already zoomed in: the visitor is looking closer, not turning the page.
            start = event.touches.length === 1 && (window.visualViewport?.scale ?? 1) <= 1 ? event.touches[0] : null;
        }, { passive: true });

        stage.addEventListener('touchend', (event) => {
            if (! start) {
                return;
            }

            const deltaX = event.changedTouches[0].clientX - start.clientX;
            const deltaY = event.changedTouches[0].clientY - start.clientY;
            start = null;

            if (Math.abs(deltaX) > 48 && Math.abs(deltaX) > Math.abs(deltaY)) {
                (deltaX < 0 ? next : previous)();
            }
        });
    }

    byId('viewer-next').addEventListener('click', next);
    byId('viewer-prev').addEventListener('click', previous);
    byId('viewer-close').addEventListener('click', () => dialog.close());
    selectButton.addEventListener('click', () => selection.toggle(shown[index].id));
    stage.addEventListener('click', (event) => {
        if (event.target === stage) {
            dialog.close();
        }
    });
    initSwipe();

    // The mouse wheel scrolls the strip sideways.
    strip.addEventListener('wheel', (event) => {
        if (Math.abs(event.deltaY) > Math.abs(event.deltaX)) {
            event.preventDefault();
            strip.scrollLeft += event.deltaY;
        }
    }, { passive: false });

    document.addEventListener('keydown', (event) => {
        if (! dialog.open || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        const action = {
            ArrowRight: next,
            ArrowLeft: previous,
            Home: () => show(0),
            End: () => show(shown.length - 1),
            s: () => selection.toggle(shown[index].id),
        }[event.key.length === 1 ? event.key.toLowerCase() : event.key];

        if (action) {
            event.preventDefault();
            action();
        }
    });

    selection.onChange(() => {
        if (dialog.open) {
            drawSelection();
        }
    });

    return {
        open(id, list = photos) {
            shown = list;
            index = Math.max(0, shown.findIndex((photo) => photo.id === id));
            buildStrip();
            dialog.showModal();
            show(index, 0, false);
            // Start on the strip, so that Enter or Space cannot change the selection by surprise.
            (strip.offsetHeight ? strip.children[index] : byId('viewer-close')).focus({ preventScroll: true });
        },
        onClose: (listener) => dialog.addEventListener('close', () => listener(shown[index].id)),
    };
}

/** The selected photos, in the order of the gallery, to check them before the download. */
function initReview(photos, selection, viewer) {
    const dialog = byId('review');
    const list = byId('review-list');
    const undoButton = byId('review-undo');
    const items = new Map();
    let removedIds = []; // Last removal, for "Annuler le retrait".

    function createItem(photo) {
        const item = byId('review-template').content.firstElementChild.cloneNode(true);
        const img = item.querySelector('img');
        const openButton = item.querySelector('.photo-open');
        const removeButton = item.querySelector('.review-remove');

        item.style.setProperty('--ratio', photo.ratio);
        item.querySelector('span').textContent = photo.sectionName;
        img.src = photo.thumbnail;
        img.alt = photo.alt;
        openButton.setAttribute('aria-label', `Agrandir : ${photo.alt}`);
        openButton.addEventListener('click', () => viewer.open(photo.id, selection.photos()));
        removeButton.setAttribute('aria-label', `Retirer : ${photo.alt}`);
        removeButton.addEventListener('click', () => {
            const position = Array.from(list.children).indexOf(item);

            remove([photo.id]);
            (list.children[Math.min(position, list.children.length - 1)]?.querySelector('.review-remove') ?? undoButton).focus();
        });

        return item;
    }

    function itemOf(photo) {
        if (! items.has(photo.id)) {
            items.set(photo.id, createItem(photo));
        }

        return items.get(photo.id);
    }

    function remove(ids) {
        removedIds = ids;
        selection.set(ids, false);
    }

    function draw() {
        const isEmpty = selection.count() === 0;

        list.replaceChildren(...selection.photos().map(itemOf));
        removedIds = removedIds.filter((id) => ! selection.has(id));
        undoButton.hidden = removedIds.length === 0;
        byId('review-clear').hidden = isEmpty;
        byId('review-hint').hidden = isEmpty;
        byId('review-empty').hidden = ! isEmpty;
    }

    byId('review-btn').addEventListener('click', () => {
        removedIds = [];
        draw();
        dialog.showModal();
        dialog.querySelector('.review-body').scrollTop = 0;
    });

    byId('review-clear').addEventListener('click', () => {
        remove(selection.photos().map((photo) => photo.id));
        undoButton.focus();
    });

    undoButton.addEventListener('click', () => {
        const firstRestored = photos.find((photo) => removedIds.includes(photo.id));

        selection.set(removedIds, true);
        itemOf(firstRestored).querySelector('.review-remove').focus();
    });

    all('[data-review-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));

    dialog.addEventListener('close', () => {
        const target = selection.count() > 0 ? byId('review-btn') : document.querySelector('[data-select-photo]');
        target.focus({ preventScroll: true });
    });

    // Back from the viewer: focus the last photo seen, in the review or in the gallery.
    viewer.onClose((id) => {
        if (dialog.open) {
            (items.get(id)?.isConnected ? items.get(id).querySelector('.photo-open') : dialog.querySelector('[data-review-close]')).focus();

            return;
        }

        const openButton = document.querySelector(`.photo[data-photo-id="${id}"] [data-open-photo]`);
        openButton.focus({ preventScroll: true });
        openButton.scrollIntoView({ block: 'nearest', behavior: 'instant' });
    });

    selection.onChange(() => {
        if (dialog.open) {
            draw();
        }
    });
}

function initSelectionDownload(selection) {
    const buttons = all('[data-download-selection]');
    let busyTimer = null;

    function draw(isBusy) {
        clearTimeout(busyTimer);
        buttons.forEach((button) => {
            button.disabled = isBusy || selection.count() === 0;
            button.setAttribute('aria-busy', String(isBusy));
            button.querySelector('[data-label]').textContent = isBusy ? 'Préparation…' : 'Télécharger';
            button.querySelector('[data-label-end]').hidden = isBusy;
        });
    }

    byId('selection-download-form').addEventListener('submit', (event) => {
        if (selection.count() === 0) {
            event.preventDefault();

            return;
        }

        byId('selection-ids-container').replaceChildren(...selection.photos().map((photo) => {
            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = 'photo_ids[]';
            input.value = photo.id;

            return input;
        }));

        // The page stays open while the browser downloads: block double clicks, then give the button back.
        draw(true);
        busyTimer = setTimeout(() => draw(false), 4000);
    });

    selection.onChange(() => draw(false));
}

initGalleryPage();
