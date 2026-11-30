# VaxCare — Mobile-First Next Level

## Goal
Premium UI that **feels next-level on phones** without lag.

## Mobile (priority)
- 44–48px touch targets (buttons, nav, inputs)
- 16px inputs (no iOS zoom on focus)
- Safe-area support (notch / home indicator)
- Solid surfaces instead of heavy blur (fast GPU)
- No infinite animations / cursor glow / 3D tilt
- Drawer sidebar with large nav rows
- Full-width primary CTAs where it helps
- Tables scroll horizontally with momentum
- 2-column impact/stats on small phones
- Active press scale feedback
- Optional sticky bottom action bar utility

## Desktop
- Keeps refined layout, light effects only when `pointer: fine`

## Performance rules kept
- `prefers-reduced-motion` respected
- `animations.js` skips heavy work on coarse pointer / narrow screens
- Background attachment scroll on mobile

Version: `?v=20261129-mobi`
