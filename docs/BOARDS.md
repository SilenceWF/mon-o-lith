# Boards

An infinite whiteboard for thinking, planning and announcing. Open it from the rail ("Boards") or its launcher tile.

## Whose board is it

| Kind | Who can open it | Who can change it |
| --- | --- | --- |
| **Just me** (personal) | its owner, and people the owner shares it with one by one | the owner; people shared with as "can edit" |
| **Department** | everyone in that department | everyone in it when "let them edit" is on (the default), else its owner and people added as editors |
| **Everyone** | every signed-in person | its owner and people added as editors; "let them edit" opens it to all. The default is read-only for the rest, so it works like an announcement. A publisher can **pin** it, and people see an *Updated* marker (and a card on the home page) until they have opened it |

An administrator never opens somebody's **personal** board (they are as private as to-dos). Department and company boards can be run (renamed, shared, archived, deleted) by the owner or by anyone holding `boards.manage`; a role held for one department only works for that department's boards.

Permissions (Roles matrix, group "Boards"):

| Permission | Allows | Default roles |
| --- | --- | --- |
| `boards.view` | open boards shared with them, their departments' and everyone's | employee, manager, auditor |
| `boards.create` | start personal boards, and department boards in their own departments | employee, manager |
| `boards.publish` | start and run boards for the whole company | manager |
| `boards.manage` | run any department or company board | administrator (everything) |

After upgrading an existing Hub run `php artisan hub:sync-roles`: it adds the new permissions to the built-in roles and the launcher tile.

## On the canvas

Tools (left): select, move the canvas, sticky note, text, shapes (rectangle, rounded, ellipse, diamond, triangle), arrow, line, pen, frame, picture. Letters switch tools (`V H S T R O A L P F I`); `?` shows every shortcut.

- **Arrows stay connected.** Drag an arrow's end onto a note or shape and it sticks; moving the shape moves the arrow.
- **Frames** carry what is inside them when moved. Click their title bar to select them.
- Move, resize (corner handles, Shift keeps the proportions), nudge with arrows, align and spread several items, front/back, lock, duplicate, copy and paste (also between boards, pictures included, and plain text becomes a note).
- Pictures: drop, paste or pick a file (PNG, JPEG, WebP, GIF, up to 2 MB; big ones are shrunk in the browser first). They are re-encoded as WebP on the server and kept in private storage, served only to people who may open the board.
- Undo and redo (`Ctrl+Z`, `Ctrl+Shift+Z`), snap to grid (hold `Alt` to skip), dots, grid, lines or plain background, overview map, full screen.
- Export (menu ⋯): a PNG picture of everything on the board, or its data as JSON.
- Phones and tablets: touch to select and drag, two fingers to pan and zoom.
- Keyboard and screen readers: `Tab` moves through the items, `Enter` edits, arrows move, every item is announced with its text.

## Working together

Changes are saved a moment after you make them. Everyone who has the board open gets other people's changes within a couple of seconds (about 1.5 s when somebody else is there, otherwise every 3 s while the tab is visible; no extra service needed) and sees who else is there, with their pointers. If two people change the same item at the same time the last save wins for that item; everything else merges. If the connection drops the board keeps working and saves again when it is back ("Offline, will retry"). If your access is withdrawn while a board is open, it says so and stops.

## How it is stored

`boards`, `board_elements` (one row per item, with a revision number; deleted items stay as tombstones until `boards:prune`, scheduled daily, forgets them after 14 days), `board_members`, `board_presence`, `board_reads`. Every save raises the board's revision by one and stamps the items it touched; "what changed" is `rev > N`. Everything the browser sends is checked server-side (`ElementSchema`): unknown fields dropped, numbers clamped, text limited to 4000 characters, colours restricted to the palette or `#rrggbb`. A board holds up to 3000 items and 60 pictures; a save takes at most 300 changes. Creating, renaming, sharing, moving to another audience, archiving and deleting a board go to the audit trail.

## For module authors

`App\Services\Boards\BoardAccess` is the single place that decides who may see or change a board. `Boards` (create, duplicate, share…), `BoardSync` (save, changes, presence) and `BoardTemplates` are plain services; the canvas lives in `resources/js/board/` and is only downloaded on the board page.
