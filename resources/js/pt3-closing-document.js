export default function pt3ClosingDocument(photos, categories, defaults, evidenceUrl, limit, autodownload) {
    let sequence = 0;
    let activeRequest;
    let desktop;
    let loadOnResize;
    let drag;
    let dragFrame;
    const newSlot = (category, photo = {}) => ({
        key: sequence++, category, caption: '', retained: '', evidenceId: '', preview: '', name: '', uploadUrl: '',
        ...photo,
    });
    const slotsByCategory = Object.fromEntries(Object.keys(categories).map(category => {
        const slots = photos.filter(photo => photo.category === category).map(photo => newSlot(category, photo));
        while (slots.length < defaults[category]) slots.push(newSlot(category));
        return [category, slots];
    }));

    return {
        slotsByCategory,
        limit,
        activeSlot: null,
        selectedPhoto: null,
        draggedEvidence: null,
        choices: [],
        loaded: false,
        page: 1,
        more: false,
        search: '',
        loading: false,
        loadError: false,
        submitting: false,
        draggedKey: null,
        dropKey: null,
        sortAnnouncement: '',

        init() {
            if (evidenceUrl) {
                desktop = window.matchMedia('(min-width: 64rem)');
                loadOnResize = () => {
                    if (desktop.matches) this.ensureEvidenceLoaded();
                };
                desktop.addEventListener('change', loadOnResize);
                loadOnResize();
            }
            if (autodownload) {
                this.$nextTick(() => this.$refs.download?.click());
                const url = new URL(window.location.href);
                url.searchParams.delete('autodownload');
                window.history.replaceState(window.history.state, '', url);
            }
        },

        destroy() {
            desktop?.removeEventListener('change', loadOnResize);
            activeRequest?.abort();
            this.cancelPhotoDrag();
            for (const slot of Object.values(this.slotsByCategory).flat()) {
                this.releaseUploadPreview(slot);
            }
        },

        get groupedEvidence() {
            const groups = new Map();
            for (const photo of this.choices) {
                const stage = photo.stage || 'Lainnya';
                if (!groups.has(stage)) groups.set(stage, { stage, photos: [] });
                groups.get(stage).photos.push(photo);
            }
            return [...groups.values()];
        },

        get targetSlotLabel() {
            if (!this.activeSlot) return '';

            const { category, key } = this.activeSlot;
            const index = this.slotsByCategory[category].findIndex(slot => slot.key === key);
            return index < 0 ? '' : `${categories[category]} · ${category === 'opm' ? 'Titik' : 'Foto'} ${index + 1}`;
        },

        get photoCount() {
            return Object.values(this.slotsByCategory).flat().filter(slot => this.hasPhoto(slot)).length;
        },

        hasPhoto(slot) {
            return Boolean(slot.evidenceId || slot.retained || slot.uploadUrl);
        },

        addSlot(category) {
            const slots = this.slotsByCategory[category];
            if (slots.length < this.limit && this.photoCount < this.limit) slots.push(newSlot(category));
        },

        clearSlot(slot) {
            this.clearFileInput(slot);
            slot.evidenceId = '';
            slot.retained = '';
            slot.preview = '';
            slot.caption = '';
            slot.name = '';
            if (slot.key === this.activeSlot?.key) this.closePicker();
        },

        moveToAdjacentPhoto(slot, direction) {
            const occupied = this.slotsByCategory[slot.category].filter(photo => this.hasPhoto(photo));
            const index = occupied.findIndex(photo => photo.key === slot.key);
            const target = occupied[index + direction];
            if (index >= 0 && target) this.moveSlot(slot.category, slot.key, target.key);
        },

        moveSlot(category, fromKey, toKey) {
            const slots = this.slotsByCategory[category];
            const from = slots.findIndex(slot => slot.key === fromKey);
            const to = slots.findIndex(slot => slot.key === toKey);
            if (from === to || from < 0 || to < 0) return;

            const [slot] = slots.splice(from, 1);
            slots.splice(to, 0, slot);
            this.sortAnnouncement = `Foto ${from + 1} dipindahkan ke posisi ${to + 1}.`;
            this.$nextTick(() => this.$root.querySelector(`[data-photo-handle="${slot.key}"]`)?.focus({ preventScroll: true }));
        },

        startPhotoDrag(slot, event) {
            if (drag || !event.isPrimary || event.button !== 0) return;

            const handle = event.currentTarget;
            const grid = handle.closest('[data-photo-grid]');
            handle.setPointerCapture(event.pointerId);
            drag = {
                key: slot.key, category: slot.category, grid, handle, id: event.pointerId,
                startX: event.clientX, startY: event.clientY, x: event.clientX, y: event.clientY,
            };
        },

        trackPhotoDrag(event) {
            if (event.pointerId !== drag?.id) return;

            drag.x = event.clientX;
            drag.y = event.clientY;
            if (this.draggedKey === null && Math.hypot(drag.x - drag.startX, drag.y - drag.startY) < 5) return;

            this.draggedKey = drag.key;
            if (!dragFrame) dragFrame = requestAnimationFrame(() => this.updatePhotoDrag());
        },

        updatePhotoDrag() {
            dragFrame = null;
            if (!drag) return;

            this.dropKey = this.photoDropTarget();
            const bounds = drag.grid.getBoundingClientRect();
            if (drag.x < bounds.left || drag.x > bounds.right) return;

            const edge = 64;
            const bottomDistance = window.innerHeight - drag.y;
            const scrollStep = drag.y < edge ? -Math.ceil((edge - drag.y) / 4)
                : bottomDistance < edge ? Math.ceil((edge - bottomDistance) / 4) : 0;
            if (scrollStep) {
                const before = window.scrollY;
                window.scrollBy({ top: scrollStep, behavior: 'instant' });
                if (window.scrollY !== before) dragFrame = requestAnimationFrame(() => this.updatePhotoDrag());
            }
        },

        photoDropTarget() {
            const tile = document.elementFromPoint(drag.x, drag.y)?.closest('[data-filled-photo]');
            if (!tile || !drag.grid.contains(tile)) return null;

            const key = Number(tile.dataset.filledPhoto);
            return key === drag.key ? null : key;
        },

        finishPhotoDrag(event) {
            if (event.pointerId !== drag?.id) return;

            if (this.draggedKey !== null) {
                drag.x = event.clientX;
                drag.y = event.clientY;
                const target = this.photoDropTarget();
                if (target !== null) this.moveSlot(drag.category, drag.key, target);
            }
            this.cancelPhotoDrag();
        },

        cancelPhotoDrag(event) {
            if (!drag || (event?.pointerId !== undefined && event.pointerId !== drag.id)) return;

            const { handle, id } = drag;
            drag = null;
            if (dragFrame) cancelAnimationFrame(dragFrame);
            dragFrame = null;
            this.draggedKey = null;
            this.dropKey = null;
            if (handle.hasPointerCapture(id)) handle.releasePointerCapture(id);
        },

        openPicker(slot) {
            if (desktop?.matches && this.selectedPhoto) {
                this.assignEvidence(slot, this.selectedPhoto);
                return;
            }
            this.activeSlot = slot;
            if (desktop?.matches) {
                this.$refs.gallerySearch.focus();
            } else {
                this.$refs.picker.showModal();
            }
            this.ensureEvidenceLoaded();
        },

        closePicker() {
            if (this.$refs.picker.open) this.$refs.picker.close();
            this.activeSlot = null;
            this.selectedPhoto = null;
        },

        ensureEvidenceLoaded() {
            if ((!this.loaded || this.loadError) && !this.loading) this.loadEvidence(1);
        },

        startEvidenceDrag(photo, event) {
            this.draggedEvidence = photo;
            event.dataTransfer.effectAllowed = 'copy';
            event.dataTransfer.setData('text/plain', String(photo.id));
        },

        overEvidenceSlot(event) {
            if (!this.draggedEvidence) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
        },

        dropEvidence(slot, event) {
            if (!this.draggedEvidence) return;
            event.preventDefault();
            this.assignEvidence(slot, this.draggedEvidence);
            this.draggedEvidence = null;
        },

        async loadEvidence(page) {
            activeRequest?.abort();
            const request = new AbortController();
            activeRequest = request;
            const url = new URL(evidenceUrl, window.location.href);
            url.searchParams.set('page', page);
            url.searchParams.set('search', this.search.trim());
            this.choices = [];
            this.more = false;
            this.loading = true;
            this.loadError = false;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
                if (!response.ok) {
                    throw new Error('Gagal memuat eviden.');
                }
                const { items, more } = await response.json();
                if (activeRequest !== request) return;
                this.choices = items;
                this.page = page;
                this.more = more;
                this.loaded = true;
            } catch (error) {
                if (error.name !== 'AbortError') this.loadError = true;
            } finally {
                if (activeRequest === request) this.loading = false;
            }
        },

        choose(photo) {
            if (this.activeSlot) {
                this.assignEvidence(this.activeSlot, photo);
            } else {
                this.selectedPhoto = this.selectedPhoto?.id === photo.id ? null : photo;
            }
        },

        assignEvidence(slot, photo) {
            if (!this.canFillSlot(slot)) return;
            this.clearFileInput(slot);
            slot.retained = '';
            slot.evidenceId = photo.id;
            slot.preview = photo.url;
            slot.name = photo.label;
            if (!slot.caption) slot.caption = photo.label;
            this.closePicker();
        },

        chooseUpload(slot, input) {
            const file = input.files[0];
            if (!file) return;
            if (!this.canFillSlot(slot)) {
                input.value = '';
                return;
            }
            this.releaseUploadPreview(slot);
            slot.uploadUrl = URL.createObjectURL(file);
            slot.evidenceId = '';
            slot.retained = '';
            slot.preview = slot.uploadUrl;
            slot.name = file.name;
            if (this.activeSlot?.key === slot.key) this.closePicker();
        },

        canFillSlot(slot) {
            if (this.hasPhoto(slot) || this.photoCount < this.limit) return true;

            this.sortAnnouncement = `Maksimal ${this.limit} foto. Kosongkan salah satu slot untuk memilih foto lain.`;
            return false;
        },

        clearFileInput(slot) {
            this.$root.querySelector(`[data-upload="${slot.key}"]`).value = '';
            this.releaseUploadPreview(slot);
        },

        releaseUploadPreview(slot) {
            if (slot.uploadUrl) URL.revokeObjectURL(slot.uploadUrl);
            slot.uploadUrl = '';
        },
    };
}
