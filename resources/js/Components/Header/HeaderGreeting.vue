<script setup>
/**
 * HeaderGreeting.vue
 *
 * Bagian kiri GlobalHeader.
 *
 * ── Dua mode konten ──────────────────────────────────────────────
 *
 *   isDashboard = true  →  expanded: greeting + nama LENGKAP
 *                          collapsed: "Dashboard / Bendaharaku"
 *
 *   isDashboard = false →  expanded: judul halaman + "Bendaharaku"
 *                          collapsed: judul halaman (lebih kecil)
 *
 * ── Props ────────────────────────────────────────────────────────
 *   userName     — Nama lengkap user (bukan firstName)
 *   routeLabel   — Label halaman aktif
 *   isDashboard  — Apakah halaman aktif adalah Dashboard
 *   isCollapsed  — Scroll state: true = header mengecil
 */

import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    userName: {
        type: String,
        default: '',
    },
    routeLabel: {
        type: String,
        default: 'Bendaharaku',
    },
    subtitle: {
        type: String,
        default: 'Bendaharaku',
    },
    isDashboard: {
        type: Boolean,
        default: false,
    },
    isCollapsed: {
        type: Boolean,
        default: false,
    },
})

const { locale } = useI18n()

// ─── Greeting berdasarkan jam lokal ──────────────────────────────
const greeting = computed(() => {
    const hour = new Date().getHours()
    const isId = locale.value !== 'en'

    if (hour >= 0 && hour < 5)  return { text: isId ? 'Tengah Malam' : 'Good Night',     emoji: '🌙' }
    if (hour < 11)              return { text: isId ? 'Selamat Pagi'  : 'Good Morning',   emoji: '☀️' }
    if (hour < 15)              return { text: isId ? 'Selamat Siang' : 'Good Afternoon', emoji: '🌤️' }
    if (hour < 19)              return { text: isId ? 'Selamat Sore'  : 'Good Evening',   emoji: '🌇' }
    return                             { text: isId ? 'Selamat Malam' : 'Good Night',     emoji: '🌙' }
})

// Nama lengkap — fallback ke 'Pengguna' jika kosong
const displayName = computed(() =>
    props.userName?.trim() || 'Pengguna'
)

// Sapaan header memakai nama depan agar tetap satu baris di 390px.
const firstName = computed(() => displayName.value.split(/\s+/)[0])
</script>

<template>
    <div class="flex-1 min-w-0 pr-2">
        <Transition
            enter-active-class="transition-all duration-200 ease-out"
            enter-from-class="opacity-0 -translate-y-1"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition-all duration-150 ease-in"
            leave-from-class="opacity-100 translate-y-0"
            leave-to-class="opacity-0 -translate-y-1"
            mode="out-in"
        >
            <!--
                ── DASHBOARD EXPANDED ────────────────────────────────
                Sapaan + nama depan, subtitle dompet aktif.
            -->
            <div v-if="isDashboard && !isCollapsed" key="dashboard-expanded" class="min-w-0">
                <h1 class="text-[22px] leading-7 font-bold text-[var(--color-text-primary)] tracking-tight truncate">
                    {{ greeting.text }}, {{ firstName }}
                </h1>
                <p class="text-[14px] leading-5 text-[var(--color-text-muted)] truncate">
                    {{ subtitle }}
                </p>
            </div>

            <!--
                ── DASHBOARD COLLAPSED ───────────────────────────────
                Judul halaman + subtitle
            -->
            <div v-else-if="isDashboard && isCollapsed" key="dashboard-collapsed" class="min-w-0">
                <h1 class="text-[18px] leading-6 font-semibold text-[var(--color-text-primary)] tracking-tight truncate">
                    {{ routeLabel }}
                </h1>
                <p class="text-[12px] leading-4 text-[var(--color-text-muted)] truncate">
                    {{ subtitle }}
                </p>
            </div>

            <!--
                ── HALAMAN LAIN ──────────────────────────────────────
                Judul halaman + subtitle
            -->
            <div v-else key="page-title" class="min-w-0">
                <h1 class="text-[18px] leading-6 font-semibold text-[var(--color-text-primary)] tracking-tight truncate">
                    {{ routeLabel }}
                </h1>
                <p class="text-[12px] leading-4 text-[var(--color-text-muted)] truncate">
                    {{ subtitle }}
                </p>
            </div>
        </Transition>
    </div>
</template>
