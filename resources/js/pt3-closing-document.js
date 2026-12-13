export default function pt3ClosingDocument(photos, evidenceUrl, limit, autodownload) {
    let sequence = photos.length;
    let activeRequest;
    let desktop;
    let loadOnResize;
    let drag;
    let dragFrame;

    return {
        slots: photos.map((photo, index) => ({ ...photo, key: index })),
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
        dropIndex: -1,
        sortAnnouncement: '',

        init() {
            desktop = window.matchMedia('(min-width: 64rem)');
            loadOnResize = () => {
                if (desktop.matches) this.ensureEvidenceLoaded();
            };
            desktop.addEventListener('change', loadOnResize);
            loadOnResize();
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

        get targetSlotNumber() {
            return this.activeSlot ? this.slots.findIndex(slot => slot.key === this.activeSlot.key) + 1 : 0;
        },

        addSlot() {
            if (this.slots.length < this.limit) {
                this.slots.push({ key: sequence++, category: 'work', caption: '', retained: '', evidenceId: '', preview: '', name: '' });
            }
        },

        removeSlot(index) {
            if (this.slots[index].key === this.activeSlot?.key) this.activeSlot = null;
            this.slots.splice(index, 1);
        },

        moveSlot(from, to) {
            if (from === to || to < 0 || to >= this.slots.length) return;

            const [slot] = this.slots.splice(from, 1);
            this.slots.splice(to, 0, slot);
            this.sortAnnouncement = `Foto ${from + 1} dipindahkan ke posisi ${to + 1}.`;
            this.$nextTick(() => this.$refs.photoList.querySelector(`[data-photo-handle="${slot.key}"]`)?.focus({ preventScroll: true }));
        },

        startPhotoDrag(slot, event) {
            if (drag || !event.isPrimary || event.button !== 0 || this.slots.length < 2) return;

            const handle = event.currentTarget;
            handle.setPointerCapture(event.pointerId);
            drag = { key: slot.key, handle, id: event.pointerId, startY: event.clientY, x: event.clientX, y: event.clientY };
        },

        trackPhotoDrag(event) {
            if (event.pointerId !== drag?.id) return;

            drag.x = event.clientX;
            drag.y = event.clientY;
            if (this.draggedKey === null && Math.abs(drag.y - drag.startY) < 5) return;

            this.draggedKey = drag.key;
            if (!dragFrame) dragFrame = requestAnimationFrame(() => this.updatePhotoDrag());
        },

        updatePhotoDrag() {
            dragFrame = null;
            if (!drag) return;

            this.dropIndex = this.photoInsertionIndex();
            if (this.dropIndex < 0) return;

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

        photoInsertionIndex() {
            const list = this.$refs.photoList;
            const { left, right } = list.getBoundingClientRect();
            if (drag.x < left || drag.x > right) return -1;

            const cards = Array.from(list.children).filter(card => card.hasAttribute('data-photo-slot'));
            const index = cards.findIndex(card => {
                const { top, height } = card.getBoundingClientRect();
                return drag.y < top + height / 2;
            });

            return index === -1 ? cards.length : index;
        },

        finishPhotoDrag(event) {
            if (event.pointerId !== drag?.id) return;

            if (this.draggedKey !== null) {
                drag.x = event.clientX;
                drag.y = event.clientY;
                const insertion = this.photoInsertionIndex();
                const from = this.slots.findIndex(slot => slot.key === drag.key);
                if (insertion >= 0 && from >= 0) this.moveSlot(from, insertion > from ? insertion - 1 : insertion);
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
            this.dropIndex = -1;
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
            this.$root.querySelector('[data-upload="' + slot.key + '"]').value = '';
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
            slot.evidenceId = '';
            slot.retained = '';
            slot.preview = '';
            slot.name = file.name;
            if (this.activeSlot?.key === slot.key) this.closePicker();
        },
    };
}
