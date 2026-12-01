# DESIGN.md — Pelayanan Administrasi Kecamatan Magelang Utara (Nebula Light & Dark Redesign)

## 1. Purpose & Brand Personality
- **Product:** Pelayanan Administrasi Kecamatan Magelang Utara (Integrated Municipal Letter & E-Signature Administration Portal).
- **Aesthetic Direction:** **Nebula Civic Glass** — blends the atmospheric, breathable depth and high-contrast pill geometry of the Nebula reference system with the clarity, scannability, and trust required for public-sector administrative workflows.
- **Core Redesign Fixes Addressed:**
  - Replaces heavy navy top bars (`#0A365D`) and boxy rectangular cards with a **translucent floating glass header**, **ambient mesh-gradient hero**, and **clean border-defined surfaces**.
  - Fixes sticky-header overlap seen on long scrolled views (such as *Pengajuan Saya* and *Manajemen Akun*) by adding proper `scroll-padding-top` and non-clipping main container spacing.
  - Introduces native **Light & Dark Mode** parity via CSS custom properties (`:root` and `[data-theme="dark"]`).
- **Target Platforms & Breakpoints:**
  - Desktop Primary: `1280px` max-width container (`1440px` viewport).
  - Tablet: `768px – 1023px` (2-column service grid, collapsible horizontal stepper).
  - Mobile: `< 768px` (1-column cards, horizontally scrollable data tables with sticky action column).

---

## 2. Color Tokens (Light & Dark Mode)

All tokens use semantic CSS variables so components switch seamlessly without hardcoded overrides.

| Token | Light Mode (`:root`) | Dark Mode (`[data-theme="dark"]`) | Usage |
| :--- | :--- | :--- | :--- |
| `--bg-canvas` | `#F8FAFC` | `#080A0D` | Global page background |
| `--bg-surface` | `#FFFFFF` | `#0E1116` | Primary cards, form containers, table wrappers |
| `--bg-surface-subtle` | `#F1F5F9` | `#141820` | Table headers, recessed upload dropzones, pagination inactive |
| `--bg-surface-elevated` | `#FFFFFF` | `#181D26` | Modals, dropdown menus, active role pills |
| `--bg-glass` | `rgba(255, 255, 255, 0.78)` | `rgba(11, 13, 16, 0.80)` | Sticky navbar & floating hero badges (`backdrop-filter: blur(16px)`) |
| `--border-subtle` | `#E2E8F0` | `#1F242D` | Default 1px card, input, and table row dividers |
| `--border-strong` | `#CBD5E1` | `#2E3542` | Hover borders, secondary pill button outlines |
| `--border-accent` | `#3B82F6` | `#60A5FA` | Active selection card (*TTD Basah*), focus rings |
| `--text-primary` | `#0F172A` | `#F8FAFC` | Headings, applicant names, primary labels |
| `--text-secondary` | `#475569` | `#94A3B8` | Descriptions, table metadata, helper copy |
| `--text-muted` | `#64748B` | `#64748B` | Timestamps, file size limits, disabled labels |
| `--btn-primary-bg` | `#0F172A` | `#FFFFFF` | High-contrast Nebula primary pill CTA |
| `--btn-primary-text` | `#FFFFFF` | `#090B0E` | Primary pill CTA label |
| `--btn-secondary-bg` | `#F1F5F9` | `#1C2026` | Secondary pill CTA (*Lihat Layanan*, *Batal*, *Edit*) |
| `--btn-secondary-text` | `#0F172A` | `#F1F5F9` | Secondary pill CTA label |

### Atmospheric Hero Mesh Gradients (Nebula-Inspired)
- **Light Mode Hero (`--hero-gradient`):**
  ```css
  background:
    radial-gradient(65% 80% at 52% 45%, rgba(228, 123, 71, 0.34) 0%, transparent 65%),
    radial-gradient(70% 85% at 35% 30%, rgba(142, 194, 211, 0.45) 0%, transparent 70%),
    linear-gradient(135deg, #6E768A 0%, #838B9E 55%, #6A7285 100%);
  ```
  *(Hero text in Light Mode uses crisp `#FFFFFF` with subtle `0 1px 12px rgba(15, 23, 42, 0.18)` legibility shadow, matching `image_pew0HC.png`.)*
- **Dark Mode Hero (`--hero-gradient`):**
  ```css
  background:
    radial-gradient(60% 70% at 50% 95%, rgba(30, 58, 95, 0.38) 0%, transparent 70%),
    radial-gradient(45% 50% at 55% 100%, rgba(180, 95, 45, 0.18) 0%, transparent 65%),
    linear-gradient(180deg, #040507 0%, #090C12 100%);
  ```

### Semantic Status & Badge Tokens
Used across workflow steppers, `Dengan TTE BSrE` tags, and request status pills:

| Semantic State | Light Fill / Text / Border | Dark Fill / Text / Border | Applied To |
| :--- | :--- | :--- | :--- |
| **Success / TTE Active** | `#ECFDF5` / `#047857` / `#A7F3D0` | `rgba(16, 185, 129, 0.12)` / `#34D399` / `rgba(52, 211, 153, 0.25)` | `Dengan TTE BSrE`, `Selesai`, `Aktif`, completed stepper nodes |
| **Info / In Progress** | `#EFF6FF` / `#1D4ED8` / `#BFDBFE` | `rgba(59, 130, 246, 0.14)` / `#60A5FA` / `rgba(96, 165, 250, 0.28)` | `Sedang diproses`, `Admin` role badge, active stepper node |
| **Warning / Pending** | `#FFFBEB` / `#B45309` / `#FDE68A` | `rgba(245, 158, 11, 0.12)` / `#FBBF24` / `rgba(251, 191, 36, 0.25)` | `Diajukan`, `Belum Tersedia`, `FO` role badge |
| **Danger / Revision** | `#FEF2F2` / `#B91C1C` / `#FECACA` | `rgba(239, 68, 68, 0.12)` / `#F87171` / `rgba(248, 113, 113, 0.25)` | `Revisi`, `Nonaktifkan` button, required `*` asterisks |
| **Neutral / Manual** | `#F1F5F9` / `#475569` / `#E2E8F0` | `rgba(148, 163, 184, 0.10)` / `#94A3B8` / `rgba(148, 163, 184, 0.20)` | `Tanpa TTE (Manual)`, `Menunggu` nodes |

---

## 3. Typography
- **Font Families:**
  - **Primary UI & Headings:** `'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, sans-serif`
  - **Numerals (IDs, NIK, KK, NIP, Timestamps):** same UI font with `tabular-nums`; if digits do not align, load `'Inter'` for numbers only. No monospace font.
- **Type Scale & Line Heights:**
  - **Hero Title (`H1`):** `2.75rem` (`44px`), weight `700`, line-height `1.15`, letter-spacing `-0.025em`
  - **Page Title (`H1` inner pages):** `1.875rem` (`30px`), weight `700`, line-height `1.2`, letter-spacing `-0.02em`
  - **Section Heading (`H2`):** `1.25rem` (`20px`), weight `600`, line-height `1.35`
  - **Card Title (`H3`):** `1rem` (`16px`), weight `600`, line-height `1.4`
  - **Body / Form Input:** `0.875rem` (`14px`), weight `400`, line-height `1.55`
  - **Table Header / Eyebrow Overline:** `0.75rem` (`12px`), weight `600`, uppercase, letter-spacing `0.06em`
  - **Micro Metadata / Helper Text:** `0.75rem` (`12px`), weight `400`, line-height `1.45`
- **Numeric Rules:** Always apply `font-variant-numeric: tabular-nums;` on request numbers (`#0050`), NIK (16 digits), KK, NIP (18 digits), dates, and KPI summary counters (`8`, `1`, `5`, `29`).

---

## 4. Layout, Spacing & Elevation
- **Spacing Scale:** `4px` base unit (`4, 8, 12, 16, 20, 24, 32, 48, 64`).
- **Page Shell & Safe Scroll Offset:**
  - Sticky Top Navbar height: `68px` (`position: sticky; top: 0; z-index: 50`).
  - Main content container: `max-width: 1280px; margin: 0 auto; padding: 32px 24px 64px;` (prevents the header overlap observed on *Pengajuan Saya* and *Manajemen Akun*).
- **Border Radius System (Nebula Geometry):**
  - **Buttons, Nav Active Links, Role/Status Badges, Role Pill Selector:** `9999px` (Full Pill).
  - **Cards, Form Sections, Table Containers, Method Cards:** `16px`.
  - **Icon Containers & File Dropzones:** `12px`.
  - **Text Inputs, Selects, Date Pickers:** `10px`.
- **Elevation & Borders:**
  - Flat-first architecture inspired by Nebula Dark & Light: rely on `1px solid var(--border-subtle)` rather than heavy drop shadows.
  - Light Mode card shadow (subtle): `0 1px 3px rgba(15, 23, 42, 0.04)`.
  - Dark Mode card shadow: `none` (rely on `#080A0D` canvas vs `#0E1116` surface contrast + `1px solid #1F242D`).

---

## 5. Component Specifications

### A. Global Navigation Bar (`TopNav`)
- **Structure:** Left brand crest + two-line title (*Pelayanan Administrasi / Kecamatan Magelang Utara*), center-right navigation links (*Beranda*, *Ajukan Layanan* / *Layanan*, *Pengajuan Saya* / *Antrian Persetujuan*, *Manajemen Akun*), far-right utility cluster:
  1. **Theme Toggle Pill:** `36px × 36px` circular glass button (`Sun` / `Moon` icon) toggling `light` and `dark`.
  2. **Role Status Pill:** Rounded pill (`--bg-surface-subtle`, `1px solid var(--border-subtle)`) with an `8px` emerald/amber status dot, role title (*Staf Kelurahan Kramat Utara*), and sub-label.
  3. **Active Nav Item:** Solid white pill (`#FFFFFF` with `#0F172A` text in both modes, matching Nebula's `Get started` / active pill contrast) or subtle tinted pill.

### B. Hero Banner (`LandingHero` — *Beranda*)
- Full-bleed container (`min-height: 340px`, `border-bottom: 1px solid var(--border-subtle)`) using `--hero-gradient`.
- **Top Eyebrow Pill:** Frosted glass pill (`border-radius: 9999px`, `padding: 6px 14px`) with glowing `#34D399` dot + `"Kecamatan Magelang Utara • Pemerintah Kota Magelang"`.
- **Headline & Subtitle:** Centered `H1` + `max-width: 620px` subtitle in `#FFFFFF` (`rgba(255,255,255,0.82)` for subtitle).

### C. Service Catalog Cards (*Layanan Administrasi*)
- **Grid:** `grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 20px;` (4 columns desktop, 2 tablet, 1 mobile).
- **Card Anatomy:**
  - `36px × 36px` rounded-square (`10px` radius) icon tile (`--bg-surface-subtle`, `1px solid var(--border-subtle)`), echoing Nebula's 3-column feature icon boxes.
  - TTE Status Pill (`Dengan TTE BSrE` in Emerald or `Tanpa TTE (Manual)` in Neutral).
  - Service Title (`16px` SemiBold) + 2-line description (`13px` `--text-secondary`).
  - Bottom CTA: Full-width or left-aligned pill button (`Lihat Layanan →`).

### D. Horizontal Approval Pipeline Stepper
- Used in *Tanda Tangan Warga*, *Pengajuan Saya*, and *Antrian Persetujuan*.
- **Node States:**
  - **Completed (`Pengajuan FO`):** `24px` circle filled with emerald (`#10B981`), white checkmark, green connector line.
  - **Current / Active (`TTD Warga` / `Pemeriksaan Kasi`):** `24px` circle with `2px solid #3B82F6` ring and pulsing inner dot.
  - **Waiting (`Menunggu`):** `24px` circle with `1.5px solid var(--border-strong)`, muted label.
- **Compact Table Variant:** Inside data tables (*Pengajuan Saya*), wrap the stepper inside a `12px`-radius subtle inner container (`--bg-surface-subtle`) with `min-width: 340px` so stage text never wraps awkwardly.

