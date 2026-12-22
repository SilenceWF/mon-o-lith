@php
    $me = auth()->user();
    $colors = ['yellow', 'orange', 'red', 'pink', 'purple', 'blue', 'teal', 'green', 'gray', 'white', 'black'];
    $config = [
        'id' => $board->id,
        'rev' => $board->rev,
        'canEdit' => $canEdit,
        'archived' => $board->isArchived(),
        'surface' => $board->surface,
        'title' => $board->title,
        'me' => ['id' => $me->id, 'name' => $me->name, 'initials' => $me->initials()],
        'urls' => [
            'changes' => route('boards.changes', $board, false),
            'upload' => route('boards.upload', $board, false),
            'social' => route('boards.social', $board, false),
            'comments' => route('boards.comments.store', $board, false),
            'votes' => route('boards.votes.store', $board, false),
            'voteSession' => route('boards.votes.session', $board, false),
            'laser' => route('boards.laser', $board, false),
            'image' => route('boards.image', [$board, 'FILE'], false),
            'back' => route('boards.index', [], false),
        ],
        'pollSeconds' => max(2, min(20, (int) config('portal.boards.poll_seconds', 3))),
        'i18n' => __('boards.canvas'),
        'colors' => __('boards.colors'),
    ];
@endphp
<section class="board-stage" x-data="board(@js($config))" :data-surface="surface" :data-tool="tool" :class="{ 'is-readonly': !canEdit, 'is-pan': panning, 'is-focus': fullscreen }" aria-label="{{ __('boards.canvas.region', ['title' => $board->title]) }}">
    <script type="application/json" x-ref="data">{!! json_encode($elements, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) !!}</script>

    <div class="board-viewport" x-ref="viewport" tabindex="0" role="application" aria-label="{{ __('boards.canvas.canvas') }}" aria-describedby="board-keys">
        <div class="board-world" x-ref="world"></div>
        <div class="board-overlay" x-ref="overlay" aria-hidden="true"></div>
        {{-- Comments pinned to the canvas, dot-vote chips and laser pointers (drawn by resources/js/board/social.js). --}}
        <div class="board-social" x-ref="social"></div>
    </div>
    <p id="board-keys" class="sr-only">{{ __('boards.canvas.keys_short') }}</p>
    <p class="sr-only" role="status" aria-live="polite" x-text="announce"></p>

    {{-- Tools --}}
    <div class="board-tools glass-clear" role="toolbar" aria-orientation="vertical" aria-label="{{ __('boards.canvas.tools') }}">
        @foreach ([['select', 'bx-pointer', 'V', false], ['hand', 'bx-move', 'H', false], ['comment', 'bx-comment-detail', 'C', false], ['laser', 'bx-bullseye', 'K', false], ['sticky', 'bx-note', 'S', true], ['text', 'bx-text', 'T', true], ['shape', 'bx-shape-square', 'R', true], ['arrow', 'bx-right-arrow-alt', 'A', true], ['line', 'bx-vector', 'L', true], ['pen', 'bx-pencil', 'P', true], ['frame', 'bx-selection', 'F', true], ['image', 'bx-image-add', 'I', true]] as [$tool, $icon, $key, $edit])
            <button type="button" class="tool" @if ($edit) x-show="canEdit" @endif :class="{ 'is-on': tool === '{{ $tool }}' }" :aria-pressed="tool === '{{ $tool }}' ? 'true' : 'false'"
                aria-keyshortcuts="{{ $key }}" aria-label="{{ __('boards.tools.'.$tool) }}" title="{{ __('boards.tools.'.$tool) }} ({{ $key }})" @click="setTool('{{ $tool }}')">
                {!! icon_svg($icon, 'size-5') !!}
            </button>
        @endforeach
        <div class="tool-pop glass-clear" x-show="shapesOpen" x-cloak @click.outside="shapesOpen = false" role="group" aria-label="{{ __('boards.canvas.shapes') }}">
            @foreach (['rect' => 'bx-square', 'round' => 'bx-square-rounded', 'ellipse' => 'bx-circle', 'diamond' => 'bx-diamond', 'triangle' => 'bx-shape-triangle'] as $kind => $icon)
                <button type="button" class="tool" :class="{ 'is-on': shapeKind === '{{ $kind }}' }" aria-label="{{ __('boards.shapes.'.$kind) }}" title="{{ __('boards.shapes.'.$kind) }}" @click="pickShape('{{ $kind }}')">{!! icon_svg($icon, 'size-5') !!}</button>
            @endforeach
        </div>
        <input type="file" class="sr-only" tabindex="-1" aria-hidden="true" accept="image/png,image/jpeg,image/webp,image/gif" x-ref="file" @change="filePicked($event)">
    </div>

    {{-- Who is here, saving, menu --}}
    <div class="board-top">
        <div class="board-people glass-thin" x-show="people.length" x-cloak role="group" aria-label="{{ __('boards.canvas.here') }}">
            <template x-for="p in people.slice(0, 5)" :key="p.id"><span class="board-avatar" :class="'c' + p.color" :title="p.name" x-text="p.initials"></span></template>
            <span class="board-avatar more" x-show="people.length > 5" x-text="'+' + (people.length - 5)"></span>
            <span class="sr-only" x-text="people.map(p => p.name).join(', ')"></span>
        </div>
        <button type="button" class="board-pill glass-thin" x-show="commentCount > 0" x-cloak @click="nextComment()" :aria-label="i18n.comments_open + ' (' + commentCount + ')'" :title="i18n.comments_open">{!! icon_svg('bx-comment-detail', 'size-4') !!}<span x-text="commentCount"></span></button>
        <span class="board-pill glass-thin is-vote" x-show="votes.open" x-cloak role="status">{!! icon_svg('bxs-like', 'size-4') !!}<span x-text="i18n.social.votes_left.replace(':left', votes.left).replace(':per', votes.per)"></span></span>
        <span class="board-status glass-thin" :class="'is-' + status" role="status"><span class="dot" aria-hidden="true"></span><span x-text="statusText"></span></span>
        <div class="relative">
            <button type="button" class="tool glass-thin" @click="menuOpen = !menuOpen" :aria-expanded="menuOpen ? 'true' : 'false'" aria-haspopup="menu" aria-label="{{ __('boards.canvas.menu') }}" title="{{ __('boards.canvas.menu') }}">{!! icon_svg('bx-dots-horizontal-rounded', 'size-5') !!}</button>
            <div class="board-menu glass-strong" x-show="menuOpen" x-cloak @click.outside="menuOpen = false" @keydown.escape.stop="menuOpen = false" role="menu" aria-label="{{ __('boards.canvas.menu') }}">
                <button type="button" role="menuitem" @click="exportPng(); menuOpen = false">{!! icon_svg('bx-image', 'size-4') !!}{{ __('boards.canvas.export_png') }}</button>
                <button type="button" role="menuitem" @click="exportJson(); menuOpen = false">{!! icon_svg('bx-code-curly', 'size-4') !!}{{ __('boards.canvas.export_json') }}</button>
                <button type="button" role="menuitemcheckbox" :aria-checked="snap ? 'true' : 'false'" x-show="canEdit" @click="toggleSnap()">{!! icon_svg('bx-grid-alt', 'size-4') !!}{{ __('boards.canvas.snap') }}<span class="ms-auto text-xs font-extrabold" x-text="snap ? '{{ __('boards.canvas.on') }}' : '{{ __('boards.canvas.off') }}'"></span></button>
                <button type="button" role="menuitemcheckbox" :aria-checked="minimap ? 'true' : 'false'" @click="toggleMinimap()">{!! icon_svg('bx-map-alt', 'size-4') !!}{{ __('boards.canvas.minimap') }}<span class="ms-auto text-xs font-extrabold" x-text="minimap ? '{{ __('boards.canvas.on') }}' : '{{ __('boards.canvas.off') }}'"></span></button>
                <button type="button" role="menuitem" @click="cycleSurface(); menuOpen = false">{!! icon_svg('bx-dots-vertical-rounded', 'size-4') !!}{{ __('boards.canvas.surface') }}: <span x-text="surfaceLabel"></span></button>
                <button type="button" role="menuitem" @click="toggleFullscreen(); menuOpen = false">{!! icon_svg('bx-fullscreen', 'size-4') !!}{{ __('boards.canvas.fullscreen') }}</button>
                <template x-if="canEdit">
                    <div role="group" aria-label="{{ __('boards.canvas.vote_start') }}">
                        <button type="button" role="menuitem" x-show="!votes.open" :aria-expanded="voteMenu ? 'true' : 'false'" @click="voteMenu = !voteMenu">{!! icon_svg('bxs-like', 'size-4') !!}{{ __('boards.canvas.vote_start') }}</button>
                        <div class="vote-start" x-show="voteMenu && !votes.open" x-cloak>
                            <label for="vote-per">{{ __('boards.canvas.vote_per') }}</label>
                            <input id="vote-per" type="number" min="1" max="20" x-model="votePer" class="field">
                            <button type="button" class="btn-primary btn-sm" @click="startVote(); menuOpen = false">{{ __('boards.canvas.vote_go') }}</button>
                        </div>
                        <button type="button" role="menuitem" x-show="votes.open" @click="endVote(); menuOpen = false">{!! icon_svg('bx-stop-circle', 'size-4') !!}{{ __('boards.canvas.vote_end') }}</button>
                        <button type="button" role="menuitem" x-show="votes.open" @click="clearVotes(); menuOpen = false">{!! icon_svg('bx-eraser', 'size-4') !!}{{ __('boards.canvas.vote_clear') }}</button>
                    </div>
                </template>
                <button type="button" role="menuitem" @click="helpOpen = true; menuOpen = false">{!! icon_svg('bx-help-circle', 'size-4') !!}{{ __('boards.canvas.help') }}</button>
            </div>
        </div>
    </div>

    {{-- What is selected --}}
    <div class="board-context glass-clear" x-show="canEdit && sel" x-cloak role="toolbar" aria-label="{{ __('boards.canvas.selection') }}">
        <template x-if="sel && sel.hasColor">
            <div class="ctx-group" role="group" aria-label="{{ __('boards.canvas.color') }}">
                @foreach ($colors as $c)
                    <button type="button" class="bswatch" style="--c: var(--bc-{{ $c }})" :class="{ 'is-on': sel.color === '{{ $c }}' }" :aria-pressed="sel.color === '{{ $c }}' ? 'true' : 'false'" aria-label="{{ __('boards.colors.'.$c) }}" title="{{ __('boards.colors.'.$c) }}" @click="setColor('{{ $c }}')"></button>
                @endforeach
                <button type="button" class="bswatch none" x-show="sel.canClear" :class="{ 'is-on': sel.color === 'none' }" aria-label="{{ __('boards.colors.none') }}" title="{{ __('boards.colors.none') }}" @click="setColor('none')"></button>
            </div>
        </template>
        <template x-if="sel && sel.hasText">
            <div class="ctx-group" role="group" aria-label="{{ __('boards.canvas.text') }}">
                <button type="button" class="tool" aria-label="{{ __('boards.canvas.smaller') }}" title="{{ __('boards.canvas.smaller') }}" @click="stepFont(-1)">{!! icon_svg('bx-minus', 'size-4') !!}</button>
                <span class="ctx-num" x-text="sel.fs" aria-hidden="true"></span>
                <button type="button" class="tool" aria-label="{{ __('boards.canvas.larger') }}" title="{{ __('boards.canvas.larger') }}" @click="stepFont(1)">{!! icon_svg('bx-plus', 'size-4') !!}</button>
                <button type="button" class="tool" x-show="sel.isText" :class="{ 'is-on': sel.bold }" :aria-pressed="sel.bold ? 'true' : 'false'" aria-label="{{ __('boards.canvas.bold') }}" title="{{ __('boards.canvas.bold') }} (Ctrl+B)" @click="toggleProp('bold')">{!! icon_svg('bx-bold', 'size-4') !!}</button>
                <button type="button" class="tool" x-show="sel.isText" :class="{ 'is-on': sel.italic }" :aria-pressed="sel.italic ? 'true' : 'false'" aria-label="{{ __('boards.canvas.italic') }}" title="{{ __('boards.canvas.italic') }} (Ctrl+I)" @click="toggleProp('italic')">{!! icon_svg('bx-italic', 'size-4') !!}</button>
                <button type="button" class="tool" x-show="sel.isText || sel.isShape" :aria-label="'{{ __('boards.canvas.align') }}: ' + sel.align" title="{{ __('boards.canvas.align') }}" @click="cycleAlign()">
                    <span x-show="sel.align === 'left'">{!! icon_svg('bx-align-left', 'size-4') !!}</span><span x-show="sel.align === 'center'">{!! icon_svg('bx-align-middle', 'size-4') !!}</span><span x-show="sel.align === 'right'">{!! icon_svg('bx-align-right', 'size-4') !!}</span>
                </button>
            </div>
        </template>
        <template x-if="sel && sel.isShape">
            <div class="ctx-group" role="group" aria-label="{{ __('boards.canvas.shapes') }}">
                @foreach (['rect' => 'bx-square', 'round' => 'bx-square-rounded', 'ellipse' => 'bx-circle', 'diamond' => 'bx-diamond', 'triangle' => 'bx-shape-triangle'] as $kind => $icon)
                    <button type="button" class="tool" :class="{ 'is-on': sel.kind === '{{ $kind }}' }" :aria-pressed="sel.kind === '{{ $kind }}' ? 'true' : 'false'" aria-label="{{ __('boards.shapes.'.$kind) }}" title="{{ __('boards.shapes.'.$kind) }}" @click="setProp('kind', '{{ $kind }}')">{!! icon_svg($icon, 'size-4') !!}</button>
                @endforeach
            </div>
        </template>
        <template x-if="sel && sel.isLine">
            <div class="ctx-group" role="group" aria-label="{{ __('boards.canvas.line') }}">
                <button type="button" class="tool" :class="{ 'is-on': sel.tail === 'arrow' }" :aria-pressed="sel.tail === 'arrow' ? 'true' : 'false'" aria-label="{{ __('boards.canvas.arrow_start') }}" title="{{ __('boards.canvas.arrow_start') }}" @click="setProp('tail', sel.tail === 'arrow' ? 'none' : 'arrow')">{!! icon_svg('bx-left-arrow-alt', 'size-4') !!}</button>
                <button type="button" class="tool" :class="{ 'is-on': sel.head === 'arrow' }" :aria-pressed="sel.head === 'arrow' ? 'true' : 'false'" aria-label="{{ __('boards.canvas.arrow_end') }}" title="{{ __('boards.canvas.arrow_end') }}" @click="setProp('head', sel.head === 'arrow' ? 'none' : 'arrow')">{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</button>
                <button type="button" class="tool" :class="{ 'is-on': sel.curve }" :aria-pressed="sel.curve ? 'true' : 'false'" aria-label="{{ __('boards.canvas.curve') }}" title="{{ __('boards.canvas.curve') }}" @click="toggleProp('curve')">{!! icon_svg('bx-revision', 'size-4') !!}</button>
                <button type="button" class="tool" :class="{ 'is-on': sel.dash }" :aria-pressed="sel.dash ? 'true' : 'false'" aria-label="{{ __('boards.canvas.dashed') }}" title="{{ __('boards.canvas.dashed') }}" @click="toggleProp('dash')">{!! icon_svg('bx-dots-horizontal', 'size-4') !!}</button>
            </div>
        </template>
        <template x-if="sel && sel.hasWidth">
            <div class="ctx-group" role="group" aria-label="{{ __('boards.canvas.thickness') }}">
                <button type="button" class="tool" aria-label="{{ __('boards.canvas.thinner') }}" title="{{ __('boards.canvas.thinner') }}" @click="stepWidth(-1)">{!! icon_svg('bx-minus', 'size-4') !!}</button>
                <span class="ctx-num" x-text="sel.width" aria-hidden="true"></span>
                <button type="button" class="tool" aria-label="{{ __('boards.canvas.thicker') }}" title="{{ __('boards.canvas.thicker') }}" @click="stepWidth(1)">{!! icon_svg('bx-plus', 'size-4') !!}</button>
            </div>
        </template>
        <div class="ctx-group" role="group" aria-label="{{ __('boards.canvas.arrange') }}" x-show="sel">
            <template x-if="sel && sel.count > 1">
                <span class="contents">
                    <button type="button" class="tool" aria-label="{{ __('boards.canvas.align_left') }}" title="{{ __('boards.canvas.align_left') }}" @click="align('left')">{!! icon_svg('bx-align-left', 'size-4') !!}</button>
                    <button type="button" class="tool" aria-label="{{ __('boards.canvas.align_center') }}" title="{{ __('boards.canvas.align_center') }}" @click="align('center')">{!! icon_svg('bx-align-middle', 'size-4') !!}</button>
                    <button type="button" class="tool" aria-label="{{ __('boards.canvas.align_top') }}" title="{{ __('boards.canvas.align_top') }}" @click="align('top')">{!! icon_svg('bx-up-arrow-alt', 'size-4') !!}</button>
                    <button type="button" class="tool" aria-label="{{ __('boards.canvas.align_middle') }}" title="{{ __('boards.canvas.align_middle') }}" @click="align('middle')">{!! icon_svg('bx-vertical-center', 'size-4') !!}</button>
                    <button type="button" class="tool" x-show="sel.count > 2" aria-label="{{ __('boards.canvas.distribute_h') }}" title="{{ __('boards.canvas.distribute_h') }}" @click="distribute('x')">{!! icon_svg('bx-move-horizontal', 'size-4') !!}</button>
                    <button type="button" class="tool" x-show="sel.count > 2" aria-label="{{ __('boards.canvas.distribute_v') }}" title="{{ __('boards.canvas.distribute_v') }}" @click="distribute('y')">{!! icon_svg('bx-move-vertical', 'size-4') !!}</button>
                </span>
            </template>
            <button type="button" class="tool" aria-label="{{ __('boards.canvas.to_front') }}" title="{{ __('boards.canvas.to_front') }} (])" @click="arrange('front')">{!! icon_svg('bx-layer-plus', 'size-4') !!}</button>
            <button type="button" class="tool" aria-label="{{ __('boards.canvas.to_back') }}" title="{{ __('boards.canvas.to_back') }} ([)" @click="arrange('back')">{!! icon_svg('bx-layer-minus', 'size-4') !!}</button>
            <button type="button" class="tool" :class="{ 'is-on': sel && sel.locked }" :aria-pressed="sel && sel.locked ? 'true' : 'false'" aria-label="{{ __('boards.canvas.lock') }}" title="{{ __('boards.canvas.lock') }} (Ctrl+L)" @click="toggleLock()"><span x-show="!(sel && sel.locked)">{!! icon_svg('bx-lock-open', 'size-4') !!}</span><span x-show="sel && sel.locked">{!! icon_svg('bx-lock', 'size-4') !!}</span></button>
            <button type="button" class="tool" aria-label="{{ __('boards.canvas.duplicate') }}" title="{{ __('boards.canvas.duplicate') }} (Ctrl+D)" @click="duplicate()">{!! icon_svg('bx-copy', 'size-4') !!}</button>
            <button type="button" class="tool danger" aria-label="{{ __('boards.canvas.delete') }}" title="{{ __('boards.canvas.delete') }} (Del)" @click="remove()">{!! icon_svg('bx-trash', 'size-4') !!}</button>
        </div>
    </div>

    {{-- View --}}
    <div class="board-view">
        <div class="board-bar glass-clear" role="group" aria-label="{{ __('boards.canvas.history') }}" x-show="canEdit">
            <button type="button" class="tool" :disabled="!canUndo" aria-label="{{ __('boards.canvas.undo') }}" title="{{ __('boards.canvas.undo') }} (Ctrl+Z)" @click="undo()">{!! icon_svg('bx-undo', 'size-5') !!}</button>
            <button type="button" class="tool" :disabled="!canRedo" aria-label="{{ __('boards.canvas.redo') }}" title="{{ __('boards.canvas.redo') }} (Ctrl+Shift+Z)" @click="redo()">{!! icon_svg('bx-redo', 'size-5') !!}</button>
        </div>
        <div class="board-bar glass-clear" role="group" aria-label="{{ __('boards.canvas.zoom') }}">
            <button type="button" class="tool" aria-label="{{ __('boards.canvas.zoom_out') }}" title="{{ __('boards.canvas.zoom_out') }} (-)" @click="zoomBy(1 / 1.25)">{!! icon_svg('bx-zoom-out', 'size-5') !!}</button>
            <button type="button" class="tool ctx-pct" :aria-label="zoomPct + '%. ' + i18n.zoom_100" title="{{ __('boards.canvas.zoom_100') }} (Shift+0)" @click="zoom100()" x-text="zoomPct + '%'"></button>
            <button type="button" class="tool" aria-label="{{ __('boards.canvas.zoom_in') }}" title="{{ __('boards.canvas.zoom_in') }} (+)" @click="zoomBy(1.25)">{!! icon_svg('bx-zoom-in', 'size-5') !!}</button>
            <button type="button" class="tool" aria-label="{{ __('boards.canvas.zoom_fit') }}" title="{{ __('boards.canvas.zoom_fit') }} (Shift+1)" @click="zoomFit()">{!! icon_svg('bx-fullscreen', 'size-5') !!}</button>
        </div>
    </div>
    <canvas class="board-minimap glass-thin" x-ref="minimapCanvas" x-show="minimap" x-cloak width="176" height="120" aria-hidden="true"></canvas>

    {{-- Empty --}}
    <div class="board-empty" x-show="empty" x-cloak aria-hidden="true">
        <span>{!! icon_svg('bx-customize', 'size-10') !!}</span>
        <p x-text="canEdit ? i18n.empty_edit : i18n.empty_view"></p>
    </div>

    {{-- If the board stops being yours to open --}}
    <div class="board-lost glass-strong" x-show="lost" x-cloak role="alert">
        <p class="font-extrabold" x-text="i18n.lost"></p>
        <a class="btn-primary btn-sm mt-3" href="{{ route('boards.index') }}" wire:navigate>{{ __('boards.title') }}</a>
    </div>

    {{-- Keyboard help --}}
    <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" x-show="helpOpen" x-cloak role="dialog" aria-modal="true" aria-labelledby="bh-title" @keydown.escape.window="helpOpen = false">
        <div class="absolute inset-0 bg-black/45" @click="helpOpen = false"></div>
        <div class="glass-strong sheet-in relative max-h-[92dvh] w-full max-w-2xl !rounded-3xl flex flex-col" x-trap.noscroll="helpOpen">
            <div class="min-h-0 space-y-4 overflow-y-auto p-6 rounded-3xl">
            <div class="flex items-start justify-between gap-3">
                <h2 id="bh-title" class="text-2xl">{{ __('boards.canvas.help') }}</h2>
                <button type="button" class="icon-btn -me-2 -mt-1" @click="helpOpen = false" aria-label="{{ __('boards.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
            </div>
            <dl class="grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2">
                @foreach (__('boards.keys') as [$keys, $what])
                    <div class="flex items-baseline justify-between gap-3 border-b border-line/50 py-1"><dt class="font-bold">{{ $what }}</dt><dd class="text-end"><kbd class="rounded bg-soft px-1.5 py-0.5 font-bold">{{ $keys }}</kbd></dd></div>
                @endforeach
            </dl>
            </div>
        </div>
    </div>
</section>
