// The board page's Alpine component. The canvas engine is only fetched on the board page (it is not part of the main bundle).
// The engine lives in a closure, not on the component: Alpine would otherwise wrap every item in a reactive proxy.

export function registerBoard(Alpine) {
    Alpine.data('board', (cfg) => {
        let board = null;
        const call = (name) => (...args) => board?.[name](...args);

        return {
            // what the buttons and menus around the canvas show
            tool: 'select', shapeKind: 'rect', shapesOpen: false, sel: null, zoomPct: 100, canUndo: false, canRedo: false, people: [],
            status: 'saved', statusText: '', canEdit: cfg.canEdit && !cfg.archived, snap: true, minimap: false, surface: cfg.surface,
            menuOpen: false, voteMenu: false, votePer: 5, votes: { open: false, left: 0, per: 5 }, commentCount: 0, helpOpen: false, announce: '', empty: false, lost: false, panning: false, fullscreen: false, i18n: cfg.i18n,

            get surfaceLabel() {
                return this.i18n.surfaces?.[this.surface] ?? this.surface;
            },

            async init() {
                const { Board } = await import('./engine.js');
                const elements = JSON.parse(this.$refs.data.textContent || '[]');
                board = new Board(this, cfg, elements, {
                    stage: this.$root, viewport: this.$refs.viewport, world: this.$refs.world, overlay: this.$refs.overlay,
                    minimap: this.$refs.minimapCanvas, file: this.$refs.file, social: this.$refs.social,
                });
                board.start();
                this.$root.__board = board; // for tests and debugging
            },

            destroy() {
                board?.destroy();
                board = null;
            },

            setTool: call('setTool'),
            pickShape: call('pickShape'),
            undo: call('undo'),
            redo: call('redo'),
            zoomBy: call('zoomBy'),
            zoomFit: call('zoomFit'),
            zoom100: call('zoom100'),
            setColor: call('setColor'),
            stepFont: call('stepFont'),
            stepWidth: call('stepWidth'),
            toggleProp: call('toggleProp'),
            cycleAlign: call('cycleAlign'),
            setProp: call('setProp'),
            align: call('align'),
            distribute: call('distribute'),
            arrange: call('arrange'),
            toggleLock: call('toggleLock'),
            duplicate: call('duplicate'),
            remove: call('remove'),
            exportPng: call('exportPng'),
            exportJson: call('exportJson'),
            toggleSnap: call('toggleSnap'),
            toggleMinimap: call('toggleMinimap'),
            cycleSurface: call('cycleSurface'),
            toggleFullscreen: call('toggleFullscreen'),
            nextComment: () => board?.social.next(),
            startVote() {
                board?.social.session('open', Number(this.votePer) || 5);
                this.voteMenu = false;
            },
            endVote: () => board?.social.session('close'),
            clearVotes: () => board?.social.session('clear'),

            filePicked(event) {
                board?.filePicked(event.target.files);
                event.target.value = '';
            },
        };
    });
}
