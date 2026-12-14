# Full Page layout

**Intent:** give one widget the whole screen (landscape or portrait), with its
variation selectable, defaulting to the large hero version.

**Design (approved):**
- One layout, `full_page` (`F01`), orientation `any`, listed under an "Either
  orientation" heading. Rotations and page editor never flag it as mixed.
- One required slot. No page title, footer strip or side panels. Background and
  weather effects stay.
- Accepts every widget type, including Weather HUD.
- Variation dropdown offers all the large variations. Weather: Full HUD
  (default), 7-Day Spread, Editorial Brief.
- Photo frame and custom HTML are edge to edge (main uses: photo frame, menu
  board, ad display); other widgets keep a small margin.
- Switching an existing page to Full Page carries over its main stage widget.

**Approaches:**
- A new slot size `full_page` whose mode lists are built from `full_stage` plus
  `hero`, rendered by the existing `full_stage` paths (picked: one registry
  change, no per-renderer edits).
- Reuse `full_stage` as is (rejected: the dropdown would miss the hero
  variations, such as the weather brief).
- Two layouts, landscape and portrait (rejected: duplicates the same thing).

**Non-goals:** new widget renderers or new visual variations.
