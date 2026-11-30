# VaxCare — Full Advanced UI Pass

## Status
Complete visual overhaul to **full advanced** premium SaaS level.

## Major additions (on top of Next Level pass)

### Typography
- Google Fonts: **Inter** (body) + **Plus Jakarta Sans** (display/headings)
- Tighter letter-spacing, refined hierarchy
- Loaded with preconnect for performance

### Cinematic Landing
- Ambient radial light orbs behind hero
- Gradient text on emphasized words
- Premium eyebrow badge with live pulse dot
- Advanced image frame with inner highlight
- Floating cards with stronger glass + shadow
- Header blur intensifies on scroll
- Hero image + floating card parallax on mouse move

### Dashboard & App Shell
- Elevated content cards (20px radius, soft dual shadows)
- Stronger stat cards with larger display numbers
- Gradient brand icons throughout
- Refined table headers and hover states
- Page headers with display font

### Auth Experience
- Full-viewport mesh + floating orbs
- Large glass auth card (28px radius)
- Gradient top accent bar
- Oversized brand icon with glow
- Soft header gradient wash
- Polished form controls and primary CTA

### Interactions (JS)
- Soft cursor glow that follows mouse (desktop)
- Header scroll state class
- Smooth anchor scrolling
- Hero visual parallax (image tilt + floating card drift)
- Previous: magnetic buttons, 3D card tilt, reveal on scroll, count-up, progress bar

### Design Tokens
- `--font-sans` / `--font-display`
- `--shadow-soft` / `--shadow-float`
- `--gradient-brand` / `--gradient-brand-soft`
- Consistent use across components

## Files
- `assets/css/style.css` (~3735 lines)
- `assets/js/animations.js` (~393 lines)
- `includes/header.php` — fonts + version
- Public pages — fonts + version
- `includes/footer.php` — script version

## How to use
1. Extract into XAMPP `htdocs`
2. Hard refresh browser (Ctrl+Shift+R) so new CSS/JS load
3. Toggle dark mode to verify both themes
4. On desktop: move mouse over hero and buttons to see advanced interactions

No PHP logic or database changes.
