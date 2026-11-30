# Location Picker — OpenStreetMap + Leaflet (No API Key)

## What is used now
- **Leaflet** (map library) + **OpenStreetMap** tiles
- **Nominatim** for search + reverse geocoding
- **No Google Maps API key required**

## Features
- Search hospital / area / address
- Click anywhere on the map to drop a pin
- Drag the marker to fine-tune
- Reverse geocode → auto-fills `address`, `city`, `location` fields
- “Use My Current Location” button
- Address preview + Confirm button

## Where it appears
- Hospital Registration → `public/register.php?role=hospital`
- Hospital Profile edit → `hospital/profile.php`
- Hospital Dashboard shows location card (address based)

## Files
| File | Role |
|------|------|
| `assets/js/maps.js` | Full picker logic (Leaflet + Nominatim) |
| `hospital/profile.php` | Map UI + script load |
| `public/register.php` | Map UI + script load (hospital role) |
| `hospital/dashboard.php` | Read-only location display |

## Database note
`hospitals` table still has **no latitude/longitude columns**.  
Coordinates are used only while picking; saved data remains in `address`, `city`, `location`.

## How to test
1. Open Hospital Registration or Profile page.
2. Map should load (OpenStreetMap tiles).
3. Type an area name in the search box and press Enter.
4. Click the map or drag the marker.
5. Address / City / Location fields update automatically.
6. Click **Confirm Location**, then Save the form.
