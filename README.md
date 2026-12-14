# myvyu

**An ambient wall-display & information dashboard platform built with PHP 8.5, SQLite, and vanilla JavaScript — styled after the [Huddashi Design System](https://github.com/zeighy/huddashi-design).**

Designed for wall-mounted monitors, tablets, kitchen displays, and Raspberry Pi kiosks, `myvyu` pairs calm, zero-scroll 16:9 and 9:16 architectural layouts with reusable cached widgets, choreographed screen rotations, live weather-reactive skies, and global or per-page theme customization — all in a single lightweight Docker container with zero build tools or external database required.

![myvyu Ambient Display Overview](docs/screenshots/display-overview.png)

---

## Preview Gallery

### Full Atmospheric Weather HUD (`L03 · HUD Showcase`)
![Weather HUD Display](docs/screenshots/display-weather-hud.png)

### Dual Horizon Briefing (`L04 · Dual Horizon`)
*50/50 Night Slate + Matte Paper split pairing an expanding 7-day forecast with a live RSS headlines wire and transit status footer.*
![Dual Horizon Display](docs/screenshots/display-widgets-showcase.png)

### Internal Admin Console (`Port 8081`)
Manage display layouts, reusable widgets, screen rotations, and unique unguessable display links:
![Admin Display Pages](docs/screenshots/admin-pages.png)

### Global & Per-Page Theme, Background & Motion Studio
Customize key theme colors via 8 curated presets or individual hex pickers, choose from 12+ ambient canvas effects or a custom iframe background, apply frosted glass blur, and toggle weather-reactive sky conditions:
![Admin Theme & Motion Studio](docs/screenshots/admin-theme-studio.png)

---

## Key Features

- **Dual-Port Isolation**: Strict Nginx separation between the public/kiosk **Display Port (`:8080`)** and the internal **Admin Console (`:8081`)**. Visiting `/` on `:8080` shows a neutral standby screen with zero links to Admin.
- **8 Architectural 16:9 Layouts**: Asymmetric Night Slate + Matte Paper splits (`L01`–`L03` plus mirrored left-rail variants `L01L`–`L03L`), 50/50 Dual Horizon (`L04`), and Tri-Column Wall (`L05`) — with automatic slot adaptation and dark/light substrate contrast.
- **3 Portrait 9:16 Layouts** for vertically mounted screens: Stacked Briefing (`P01`), Twin Panel Split (`P02`), and Tall HUD Showcase (`P03`). Rotation playlists show a reminder (without blocking the save) when they mix landscape and portrait pages.
- **Full Page Layout** (`F01`): one widget across the whole screen, landscape or portrait, with a choice of its large display variations. Photo frames and custom HTML run edge to edge, for photo displays, menu boards and signage. It never triggers the mixed-orientation reminder.
- **13 Reusable, Self-Contained Widgets**: Configure a widget once, clone it for different feeds/locations, and slot it onto any number of pages. External feeds are cached per widget in SQLite (`widget_cache`) with stale-while-error fallback.
- **Zero-OAuth Live Integrations**: Pull live data without complex OAuth apps — Open-Meteo weather, `.ics`/`webcal://` & Basic-Auth CalDAV calendars, RSS/Atom news with high-res photography, multi-agency transit feeds, Yahoo Finance & CoinGecko quotes, Wikimedia POTD, and external task providers (Todoist, Home Assistant, Vikunja, CalDAV VTODO) plus mobile-friendly shareable CRUD task lists (`/list/<token>`).
- **Screen Rotation Playlists (`/r/<token>`)**: Cycle through ordered display pages with per-slide dwell times, 6 zero-overshoot transitions (`crossfade`, `slide`, `rise`, `wipe`, `zoom`, `cut`), **Whole Page** or **Individual Widgets (Staggered)** transition scopes, and per-rotation **Content Scale** and **Text Size** settings that enlarge layouts and typography for small high-resolution wall panels.
- **Theme, Ambient Background & Weather Atmosphere Studio**:
  - **8 Curated Presets + Custom Palette** (8 editable color tokens) globally or overridden per page.
  - **12 Ambient Canvas Effects + Custom Background URL (Iframe)**: Luminous Motes, Constellation Mesh, Flowing Aurora Curtains, Horizon Grid, Randomized Living Circuit Board, FTL Starfield Warp, Ocean Surface Dot Wave, Deep Ocean Rising Bubbles, Digital Telemetry Rain, Orbital Radar Sweep, Topographic Contours, Rising Embers, Horizon Ribbons Only, Static Off, or any embeddable webpage URL.
  - **Theme-Tinted Frosted Background Blur** (`Off`, `Light Frost`, `Heavy Frost`) layered over the background animation and strictly beneath the weather layer and widgets.
  - **9 Weather-Reactive Sky Conditions**: Clear Sunbeams, Clear Starry Night, Partly Cloudy, Overcast, Mist & Fog, Light Drizzle, Rain Showers, Snowfall, and Thunderstorm (`Auto` from live weather, or pinned for preview).
  - **Individual Motion Toggles & 1-Click Default Reset**: Independently toggle Light Wash, Diagonal Sheen, 60-Second Top Hairline, Weather Atmosphere, Breathing Dots, and Widget Focus Cycling.

---

## Quick Start (Docker Compose)

1. **Clone the repository:**
   ```bash
   git clone https://github.com/zeighy/myvyu.git
   cd myvyu
   ```

2. **(Optional) Configure environment variables:**
   ```bash
   cp .env.example .env
   # Edit .env to set TZ, custom host ports, or MYVYU_ADMIN_PASSWORD
   ```

3. **Build and launch:**
   ```bash
   docker compose up -d --build
   ```

4. **Open the interfaces:**
   - **Internal Admin Console**: `http://localhost:8081`
   - **Display Pages**: `http://localhost:8080/v/<page-token>` *(copy unique links from Admin → Display Pages)*
   - **Screen Rotations**: `http://localhost:8080/r/<rotation-token>` *(copy links from Admin → Rotations)*
   - **Shareable Task Lists**: `http://localhost:8080/list/<share-token>` *(enable per To-Do or Reminder widget)*

> On first boot, `myvyu` automatically initializes `/var/www/data/myvyu.sqlite` (persisted in the `myvyu_data` Docker volume) and seeds sample pages and widgets so you can preview immediately.

---

## Configuration & Environment Variables

Set these in `.env` or directly in `docker-compose.yml`:

| Variable | Default | Description |
| --- | --- | --- |
| `MYVYU_DISPLAY_HOST_PORT` | `8080` | Host port mapped to the Display server (`public_display/`). |
| `MYVYU_ADMIN_HOST_PORT` | `8081` | Host port mapped to the Admin Console (`public_admin/`). |
| `MYVYU_ADMIN_HOST_BIND` | `127.0.0.1` | Host bind IP for Admin port (`127.0.0.1` localhost-only by default; set `0.0.0.0` alongside `MYVYU_ADMIN_PASSWORD` for LAN access). |
| `TZ` | `America/New_York` | Default IANA timezone for clocks, calendars, and weather. |
| `MYVYU_DISPLAY_BASE_URL` | *(auto)* | Optional public/LAN base URL shown in Admin copy-link buttons (e.g. `http://192.168.1.50:8080`). |
| `MYVYU_ADMIN_PASSWORD` | *(empty)* | Password to enable session-based login protection on the Admin Console (`:8081`). Strongly recommended whenever `MYVYU_ADMIN_HOST_BIND` is non-localhost. |
| `MYVYU_ADMIN_ALLOWED_HOSTS` | *(localhost only when no password)* | Optional comma-separated `Host` allowlist for Admin (`:8081`). Protects unauthenticated localhost Admin against DNS rebinding. |
| `MYVYU_ALLOW_PRIVATE_NETWORKS` | `false` | Allows outbound widget fetches to RFC1918 private LAN IPs (for self-hosted Home Assistant, local CalDAV, or Vikunja). Loopback and link-local/cloud metadata (`169.254.169.254`, `fd00:ec2::254`) remain blocked. |

---

## Layouts & Widgets Reference

### Architectural Layouts (`F01`, `L01`–`L05`, `P01`–`P03`)

| Code | Layout ID | Composition |
| --- | --- | --- |
| `F01` | `full_page` | One widget across the whole screen, either orientation |
| `L01` / `L01L` | `fusion_briefing` / `_left` | 64/36 asymmetric Night Slate stage + full-height Matte Paper editorial rail (right or left) |
| `L02` / `L02L` | `fusion_split` / `_left` | 62/38 asymmetric stage + stacked Matte Paper upper panel & dark slate lower panel |
| `L03` / `L03L` | `hud_showcase` / `_left` | 65/35 full-height hero stage (supports Full Atmospheric Weather HUD) + stacked side panels |
| `L04` | `dual_horizon` | Full-width top banner over balanced 50/50 Slate and Matte Paper columns + footer strip |
| `L05` | `tri_column` | Full-width top banner over three equal architectural columns + footer strip |
| `P01` | `portrait_briefing` | **Portrait 9:16.** Dual top horizon, Night Slate hero stage, full-width Matte Paper editorial panel below + footer strip |
| `P02` | `portrait_split` | **Portrait 9:16.** Full-width top banner, hero stage, side-by-side Matte Paper & dark slate panels + footer strip |
| `P03` | `portrait_showcase` | **Portrait 9:16.** Tall top stage (supports Full Atmospheric Weather HUD), side-by-side brief & rail below + footer strip |

Portrait layouts are meant for screens turned on their side: set the display (or kiosk OS) to portrait so the browser viewport is taller than it is wide. Text and spacing come out the same physical size as a landscape page on the same panel, and the Content Scale / Text Size rotation settings work the same way. A rotation can mix landscape and portrait pages, but each page only looks right on a screen in its own orientation, so the rotation editor shows a reminder while a playlist mixes them, the page editor shows one when a layout change would mix a playlist the page belongs to, and the rotations list marks such playlists **Mixed Orientation**. None of these block saving.

Every layout also supports both **Night Slate + Matte Paper** and **Daylight Glass** substrate themes, plus selectable screen tactility (`Subpixel Grid`, `Scanlines`, or `Clean`).

### Built-In Reusable Widgets (13 Types)

| Widget | Data Source & Highlights |
| --- | --- |
| **Clock Horizon** | Live timezone clock with 24h/12h format; expands to a Statement Timepiece with a live 24-hour Daylight Horizon progress bar in hero slots. |
| **Weather** | Live [Open-Meteo](https://open-meteo.com/) current conditions, 7-day forecast, expanding daily detail cards, and editorial weather brief (no API key needed). |
| **Weather HUD** | Multi-city atmospheric telemetry stage with solar arc, wind vector compass, 12-hour spline curve, UV/AQI/visibility gauges, and `°F`/`°C` switcher. |
| **Calendar** | Multi-feed `.ics` / `webcal://` and Basic-Auth **CalDAV** sync (`REPORT` query, zero OAuth) rendered as a 2-week grid or upcoming agenda. |
| **Headlines Wire** | RSS 2.0 & Atom feeds with auto-upgraded article photography and multi-sentence excerpts; renders a Center-Stage Editorial Showcase in hero slots and expanding drawers in side rails. |
| **To-Do List** | Local SQLite checklist with optional mobile-friendly **Shareable CRUD Link** (`/list/<token>`), OR live sync with **Todoist**, **Home Assistant**, **Vikunja**, or **CalDAV VTODO**. |
| **3-State Reminders** | Color-coded priority strips (`Upcoming`, `Due`, `Urgent`, `Done`) with kiosk tap-to-cycle and optional shareable `/list/<token>` CRUD link. |
| **Transit** | Built-in live support for **Toronto TTC** (subway/service alerts + Umo stop countdowns), **London TfL**, **NYC MTA**, **Boston MBTA**, **Chicago CTA**, plus generic RSS/JSON or manual routes. |
| **Markets & Crypto** | Live equities/FX via Yahoo Finance and crypto via CoinGecko with full-width SVG area sparklines and 5D/24H ranges. |
| **World Clocks** | Multi-timezone horological stations featuring live rotating SVG analog dials, digital readouts, DAY/NIGHT badges, and 24-hour solar progress bars. |
| **Ambient Photo Frame** | Rotating gallery supporting **Wikimedia Commons Picture of the Day** (automatic daily HD photo + caption) and custom image URLs. |
| **Editorial Notes** | Clean architectural briefing card with kicker, headline stat, and structured reading lines. |
| **Custom HTML / CSS / JS** | Sandboxed `iframe srcdoc` (default) or inline mount for custom widgets, web embeds, or bespoke telemetry. |

---

## Using & Customizing Displays

### 1. Creating Pages & Rotations
1. Open **Admin → Widgets** (`:8081/widgets`) to configure your weather cities, calendar URLs, RSS feeds, transit stops, or task lists.
2. Open **Admin → Display Pages** (`:8081/`) and click **+ New Display Page** (or **Layout & Slots** on an existing page) to pick a layout and assign widgets to each slot.
3. Optional: Use **Section 03 · Page Appearance & Background Override** inside any page editor to give that specific page its own theme colors, background animation/iframe URL, or frosted blur independent of Global Settings.
4. Open **Admin → Rotations** (`:8081/rotations`) to combine multiple pages into an automated slideshow playlist with custom transitions and slide durations.

### 2. Global Theme & Ambient Motion Studio
Open **Admin → Settings** (`:8081/settings`) to:
- Pick from 8 curated color presets (*Huddashi Default*, *Nordic Ice*, *Amber Studio*, *Swiss Cobalt*, *Terracotta Dusk*, *Amethyst Nocturne*, *Botanical Moss*, *Monochrome Ink*) or customize all 8 color tokens individually.
- Choose any of the 12 built-in ambient canvas effects — or **Custom Background URL (Iframe)** — and pair it with **Frosted Background Blur** (`Off` / `Light` / `Heavy`).
- Toggle individual animations (Light Wash, Slate Sheen, 60-Second Hairline, Weather Atmosphere, Breathing Dots, Widget Focus Cycling) or restore everything to default in one click.
- Active displays automatically pick up theme and motion updates on their next silent background sync (or immediately on refresh).

### 3. Kiosk / Wall-Display Mode Tips
- For Chromium / Raspberry Pi kiosks, point directly at your page or rotation URL:
  ```bash
  chromium --kiosk --noerrdialogs --disable-infobars "http://<host>:8080/r/<rotation-token>"
  ```
- Display URLs and rotation URLs use unguessable 32-character random tokens that can be rotated at any time from Admin without recreating your page or widgets.
- **Small high-resolution screens** (e.g. a 1080p panel at 15–17"): leave the kiosk browser at 100% zoom and set **Content Scale** and **Text Size** on the rotation (Admin → Rotations → Edit). Content Scale lays each slide out on a smaller virtual canvas and enlarges it to fill the screen; Text Size then boosts typography on top (small labels and body text the most, clocks and big temperatures only slightly). Layouts stay intact — lists show fewer, complete rows and long titles truncate instead of overlapping or running off screen. A good starting point for a 15–17" 1080p panel is Content Scale 175% + Text Size 150%. For a single page, create a one-slide rotation, or append `?text_scale=150` to the page URL.

---

## Important Notes & Security Considerations

- **Network Exposure & DNS Rebinding**: By default, `docker-compose.yml` binds **Port `8081` (Admin)** to `127.0.0.1` and rejects non-localhost `Host` headers whenever `MYVYU_ADMIN_PASSWORD` is empty. If you expose Admin on your LAN (`MYVYU_ADMIN_HOST_BIND=0.0.0.0`), set a strong `MYVYU_ADMIN_PASSWORD` (and optionally `MYVYU_ADMIN_ALLOWED_HOSTS`) in `.env` and place HTTPS in front of it when crossing untrusted networks.
- **SSRF & Outbound Feed Safety**: Outbound fetches cap response size (4 MiB), disable proxy overrides, validate resolved IPv4/IPv6 addresses (including embedded IPv4 prefixes) on every redirect hop, and block loopback, link-local / cloud metadata (`169.254.169.254`, `fd00:ec2::254`), non-HTTP(S) protocols, and private LAN IPs by default. If you integrate local LAN services (such as Home Assistant, Vikunja, or a LAN CalDAV server), set `MYVYU_ALLOW_PRIVATE_NETWORKS=true` in `.env`.
- **Rotation & Page Tokens**: A rotation playlist (`/r/<token>`) loads each member slide via its page URL (`/v/<page-token>`). Rotating only a rotation's token stops access to `/r/<old-token>` but does not revoke direct access to member pages that were already loaded — rotate individual page tokens as well if you need full revocation.
- **Custom HTML / JS Widget**: Default iframe mode uses `sandbox="allow-scripts"` (isolated opaque origin without `allow-same-origin`). Inline mode executes directly inside the display page — only paste code you trust.
- **Custom Background URL (Iframe)**: Target websites must permit third-party iframe embedding. Sites sending `X-Frame-Options: DENY/SAMEORIGIN` or strict `Content-Security-Policy: frame-ancestors` headers will be blocked by the browser. Self-hosted scenes, shaders, or embed-friendly pages work best.
- **Shareable Task Lists (`/list/<token>`)**: Anyone with a list's unique share URL can add, edit, toggle, and delete items on that list. You can disable or rotate the share token at any time from the widget's edit page in Admin.
- **Backups & Stored Credentials**: All pages, widgets, checklists, rotations, and settings live in `/var/www/data/myvyu.sqlite` inside the `myvyu_data` volume (mode `0750`). Because configured API tokens and CalDAV passwords are stored in that database, treat backups of `myvyu.sqlite` as sensitive secrets.

---

## Project Structure

```text
myvyu/
├── app/
│   ├── AppearanceRegistry.php      # Global & per-page theme presets, colors, blur & motion config
│   ├── Database.php                # SQLite schema initialization, migrations & initial seed
│   ├── Helpers.php                 # Token generation, HTML-safe JSON, SSRF checks, CSRF & sessions
│   ├── LayoutRegistry.php          # 16:9 landscape & 9:16 portrait layout definitions & slot specs
│   ├── WidgetRegistry.php          # 13 widget definitions, slot compatibility & adaptive modes
│   ├── Repositories/               # Page, Widget & Rotation SQLite repositories
│   └── Services/                   # Weather, Calendar/CalDAV, News, Transit, Markets, TaskSync, HTTP cache
├── docker/
│   ├── entrypoint.sh               # Container permissions, PHP security ini & env passthrough
│   └── nginx-myvyu.conf            # Dual-port Nginx config (:8080 Display / :8081 Admin)
├── docs/screenshots/               # Preview screenshots embedded in this README
├── public_admin/                   # Admin front controller & CSS/JS (:8081)
├── public_display/                 # Display front controller, Huddashi tokens, layouts & widget runtime (:8080)
├── views/                          # PHP templates for Admin UI & Display shells
├── Dockerfile
├── docker-compose.yml
├── .env.example
└── LICENSE
```

---

## License & Credits

Released under the [MIT License](LICENSE).

Built on the [`zeighy/alpine-nginx-php-pdo-sqlite`](https://hub.docker.com/r/zeighy/alpine-nginx-php-pdo-sqlite) container image and inspired by the architectural calm of the [Huddashi Design System](https://github.com/zeighy/huddashi-design).
