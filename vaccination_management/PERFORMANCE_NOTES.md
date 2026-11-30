# VaxCare — Performance Fix (Mobile Safe)

## Problem
Extreme UI layer caused lag/hang on phones and low-end devices (heavy blur, fixed aurora layers, continuous animations, cursor glow, 3D tilt).

## Fixes
1. **Mobile / coarse pointer media query** disables:
   - `body::before` / `body::after` overlays
   - All infinite animations (float, pulse, gradient flow, border spin)
   - `backdrop-filter` on navbar, cards, auth, modals
   - 3D hover transforms & shine/glow pseudo-elements
   - Cursor glow element

2. **Background**
   - `background-attachment: scroll` on mobile (no fixed paint cost)
   - Lighter single-pass gradients

3. **animations.js rewritten**
   - Heavy effects only when: desktop + fine pointer + motion allowed
   - No magnetic, spotlight, parallax, continuous RAF cursor on mobile
   - Reveal + count-up kept (lightweight IntersectionObserver)
   - Scroll progress bar desktop-only

4. **Paint containment** on cards/sidebar for cheaper layout

## Result
- Mobile: clean, static-premium UI, smooth scroll
- Desktop: mild glass + light tilt/ripple still available
- Visual identity kept (colors, spacing, typography)

Version: `?v=20261129-perf`
