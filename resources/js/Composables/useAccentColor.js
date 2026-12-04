const STYLE_TAG_ID = 'accent-color-override'

const ACCENT_PALETTES = {
    teal: {
        300: '#9EF2E6',
        400: '#82D5CA',
        500: '#4FC3B4',
        600: '#2E9E90',
        700: '#006A61',
        800: '#005049',
    },
    blue: {
        300: '#93c5fd',
        400: '#60a5fa',
        500: '#3b82f6',
        600: '#2563eb',
        700: '#1d4ed8',
        800: '#183462',
    },
    indigo: {
        300: '#a5b4fc',
        400: '#818cf8',
        500: '#6366f1',
        600: '#4f46e5',
        700: '#4338ca',
        800: '#282960',
    },
    pink: {
        300: '#f9a8d4',
        400: '#f472b6',
        500: '#ec4899',
        600: '#db2777',
        700: '#be185d',
        800: '#5e1d3d',
    },
    cyan: {
        300: '#67e8f9',
        400: '#22d3ee',
        500: '#06b6d4',
        600: '#0891b2',
        700: '#0e7490',
        800: '#024955',
    },
    rose: {
        300: '#fda4af',
        400: '#fb7185',
        500: '#f43f5e',
        600: '#e11d48',
        700: '#be123c',
        800: '#621926',
    },
}

export const DEFAULT_ACCENT = 'teal'

const LS_KEY = 'ls_accent_color'
const IS_CUSTOM_PREFIX = 'custom:'

export function isCustomColor(color) {
    return color && color.startsWith(IS_CUSTOM_PREFIX)
}

export function getColorValue(color) {
    if (isCustomColor(color)) return color.replace(IS_CUSTOM_PREFIX, '')
    return color
}

function hexToRgb(hex) {
    const result = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex)
    return result ? {
        r: parseInt(result[1], 16),
        g: parseInt(result[2], 16),
        b: parseInt(result[3], 16),
    } : null
}

function rgbToHex(r, g, b) {
    const toHex = (n) => {
        const clamped = Math.max(0, Math.min(255, Math.round(n)))
        return clamped.toString(16).padStart(2, '0')
    }
    return `#${toHex(r)}${toHex(g)}${toHex(b)}`
}

function mixColor(hex, weight) {
    const rgb = hexToRgb(hex)
    if (!rgb) return hex
    if (weight === 0) return hex
    if (weight > 0) {
        const w = Math.min(weight, 1)
        return rgbToHex(
            rgb.r + (255 - rgb.r) * w,
            rgb.g + (255 - rgb.g) * w,
            rgb.b + (255 - rgb.b) * w,
        )
    }
    const w = Math.min(-weight, 1)
    return rgbToHex(
        rgb.r * (1 - w),
        rgb.g * (1 - w),
        rgb.b * (1 - w),
    )
}

function generatePalette(baseHex) {
    const clean = baseHex.replace('#', '')
    if (clean.length === 3) {
        const r = clean[0].repeat(2)
        const g = clean[1].repeat(2)
        const b = clean[2].repeat(2)
        return generatePalette(`#${r}${g}${b}`)
    }
    return {
        300: mixColor(baseHex, 0.55),
        400: mixColor(baseHex, 0.30),
        500: baseHex,
        600: mixColor(baseHex, -0.20),
        700: mixColor(baseHex, -0.40),
        800: mixColor(baseHex, -0.60),
    }
}

function resolvePalette(color) {
    if (!color) return ACCENT_PALETTES[DEFAULT_ACCENT]
    if (isCustomColor(color)) {
        const hex = color.replace(IS_CUSTOM_PREFIX, '')
        return generatePalette(hex)
    }
    return ACCENT_PALETTES[color] || ACCENT_PALETTES[DEFAULT_ACCENT]
}

function getBrandColor(palette) {
    return palette[400] || '#82d5ca'
}

function hexToRgba(hex, alpha) {
    const rgb = hexToRgb(hex)
    if (!rgb) return `rgba(130, 213, 202, ${alpha})`
    return `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${alpha})`
}

function buildOverrideCSS(palette) {
    // Dark mode: teal terang di atas surface gelap, teks on-primary gelap.
    const darkPrimary = palette[400] || '#82d5ca'
    const darkOnPrimary = mixColor(darkPrimary, -0.82)
    const darkPrimaryContainer = palette[800] || '#005049'
    const darkOnPrimaryContainer = palette[300] || '#9ef2e6'

    // Light mode: shade 700 supaya AA di atas putih, teks putih.
    const lightPrimary = palette[700] || '#006a61'
    const lightPrimaryContainer = mixColor(palette[300] || '#9ef2e6', 0.45)
    const lightOnPrimaryContainer = palette[800] || '#005049'

    const darkVars = Object.entries(palette)
        .map(([shade, hex]) => `  --color-purple-${shade}: ${hex};`)
        .join('\n')

    // Light mode: darken each shade ~18% so purple-* utilities (bg-purple-500,
    // text-purple-400, ...) keep AA contrast on white surfaces.
    const lightVars = Object.entries(palette)
        .map(([shade, hex]) => `  --color-purple-${shade}: ${mixColor(hex, -0.18)};`)
        .join('\n')

    const hover = mixColor(darkPrimary, 0.2)
    const pressed = mixColor(darkPrimary, -0.2)
    const lightHover = mixColor(lightPrimary, -0.12)
    const lightPressed = mixColor(lightPrimary, -0.28)

    return `:root {
${darkVars}
  --color-primary: ${darkPrimary};
  --color-on-primary: ${darkOnPrimary};
  --color-primary-container: ${darkPrimaryContainer};
  --color-on-primary-container: ${darkOnPrimaryContainer};
  --color-brand: ${darkPrimary};
  --color-brand-hover: ${hover};
  --color-brand-pressed: ${pressed};
  --color-brand-on: ${darkOnPrimary};
  --color-brand-muted: ${darkPrimaryContainer};
  --color-brand-subtle: ${hexToRgba(darkPrimary, 0.12)};
  --color-brand-border: ${hexToRgba(darkPrimary, 0.34)};
  --shadow-brand: 0 4px 24px -4px ${hexToRgba(darkPrimary, 0.25)};
}

/* Light mode: darker shade scale + darker primary for AA contrast on white. */
.light {
${lightVars}
  --color-primary: ${lightPrimary};
  --color-on-primary: #ffffff;
  --color-primary-container: ${lightPrimaryContainer};
  --color-on-primary-container: ${lightOnPrimaryContainer};
  --color-brand: ${lightPrimary};
  --color-brand-hover: ${lightHover};
  --color-brand-pressed: ${lightPressed};
  --color-brand-on: #ffffff;
  --color-brand-muted: ${lightOnPrimaryContainer};
  --color-brand-subtle: ${hexToRgba(lightPrimary, 0.08)};
  --color-brand-border: ${hexToRgba(lightPrimary, 0.25)};
}`
}

export function applyAccentColor(color) {
    const palette = resolvePalette(color)
    const css = buildOverrideCSS(palette)

    let styleTag = document.getElementById(STYLE_TAG_ID)
    if (!styleTag) {
        styleTag = document.createElement('style')
        styleTag.id = STYLE_TAG_ID
        document.head.appendChild(styleTag)
    }
    styleTag.textContent = css
}

export function saveAccentColor(color) {
    if (!color) return
    localStorage.setItem(LS_KEY, color)
    applyAccentColor(color)
}

export function initAccentColor() {
    const saved = localStorage.getItem(LS_KEY)
    const color = saved || DEFAULT_ACCENT
    applyAccentColor(color)
    return color
}

export function getStoredAccentColor() {
    return localStorage.getItem(LS_KEY) || DEFAULT_ACCENT
}

export function isValidHex(hex) {
    return /^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(hex)
}

export { ACCENT_PALETTES }
