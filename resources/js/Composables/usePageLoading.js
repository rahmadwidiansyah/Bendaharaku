/**
 * usePageLoading.js
 *
 * Singleton composable — satu instance dipakai seluruh aplikasi.
 *
 * Cara kerja:
 *   1. Listen ke router.on('start')  → set isLoading=true, catat pendingUrl
 *                                       pendingUrl fallback ke window.location.pathname
 *                                       agar skeleton tampil dari halaman MANAPUN
 *   2. Listen ke router.on('finish') → tunggu MIN_MS sejak start, baru set isLoading=false
 *   3. Listen ke router.on('error')  → sama seperti finish
 *
 * currentSkeleton diturunkan dari pendingUrl (URL tujuan, bukan URL asal).
 *
 * Singleton dijaga dengan flag `initialized` agar event listener
 * tidak didaftarkan berkali-kali walau composable di-call di banyak komponen.
 *
 * contentVisible = !isLoading (dipakai layout untuk hide/show konten lama via opacity)
 */

import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'

const MIN_MS = 300 // minimum skeleton display agar tidak berkedip
const DELAY_MS = 150 // tunda tampil skeleton agar load instan dari cache tidak berkedip

// ── Singleton state (module-level, tidak di-reset antar komponen) ──
const isLoading      = ref(false)
const pendingUrl     = ref(null)   // URL tujuan yang sedang dimuat
const skeletonTimer  = ref(null)   // Timer penunda munculnya skeleton
let   startedAt      = 0
let   initialized    = false
let   finishTimeout  = null

// ── URL → nama skeleton ───────────────────────────────────────────
// Urutan penting: pattern lebih spesifik harus di atas
const SKELETON_MAP = [
    { pattern: /\/transactions\/create\/?$/,          skeleton: null                    },
    { pattern: /\/transactions\/\d+\/edit\/?$/,       skeleton: null                    },
    { pattern: /\/transactions/,                      skeleton: 'TransactionSkeleton'   },
    { pattern: /\/budgeting\/create\/?$/,             skeleton: null                    },
    { pattern: /\/budgeting/,                         skeleton: 'BudgetingSkeleton'     },
    { pattern: /\/wallets\/create\/?$/,               skeleton: null                    },
    { pattern: /\/wallets\/\d+\/edit\/?$/,            skeleton: null                    },
    { pattern: /\/wallets\/\d+\/?$/,                  skeleton: 'WalletDetailSkeleton'  },
    { pattern: /\/wallets/,                           skeleton: 'AssetSkeleton'         },
    { pattern: /\/categories\/create\/?$/,            skeleton: null                    },
    { pattern: /\/categories\/\d+\/edit\/?$/,         skeleton: null                    },
    { pattern: /\/categories\/\d+\/?$/,               skeleton: 'CategoryDetailSkeleton' },
    { pattern: /\/categories/,                        skeleton: 'CategorySkeleton'      },
    { pattern: /\/loans/,                             skeleton: 'LoansSkeleton'         },
    { pattern: /^\/$|\/dashboard/,                    skeleton: 'DashboardSkeleton'     },
    { pattern: /\/analytics/,                         skeleton: 'StatisticsSkeleton'    },
    { pattern: /^\/settings\/?$/,                     skeleton: 'SettingsSkeleton'      },
    { pattern: /\/settings\/(?:privacy\/logs|recent-changes|ai\/models|ai\/memory\/manage|ai\/memory\/[^/]+)\/?$/, skeleton: 'SettingsListSkeleton' },
    { pattern: /\/settings|\/profile/,                skeleton: 'SettingsFormSkeleton'  },
    { pattern: /\/chat/,                              skeleton: null                    },
]

/**
 * Resolve nama skeleton dari URL pathname.
 * Fallback ke 'DashboardSkeleton' jika tidak ada match.
 */
function resolveSkeletonFromUrl(pathname) {
    if (!pathname) return null
    const match = SKELETON_MAP.find(m => m.pattern.test(pathname))
    // match ditemukan tapi skeleton = null → halaman fullscreen, jangan tampilkan overlay
    if (match && match.skeleton === null) return null
    return match?.skeleton ?? 'DashboardSkeleton'
}

// ── URL → nama skeleton M3 ────────────────────────────────────────
// Map terpisah agar tema Default tidak terpengaruh. Halaman form/fullscreen
// sengaja null: indikator wavy tetap tampil, tetapi overlay skeleton tidak.
const M3_SKELETON_MAP = [
    { pattern: /\/transactions\/create/,       skeleton: null                     },
    { pattern: /\/transactions\/\d+\/edit/,    skeleton: null                     },
    { pattern: /\/transactions/,               skeleton: 'M3TransactionsSkeleton' },
    { pattern: /\/budgeting\/create/,          skeleton: null                     },
    { pattern: /\/budgeting/,                  skeleton: 'M3BudgetSkeleton'        },
    { pattern: /\/wallets\/create/,            skeleton: null                     },
    { pattern: /\/wallets\/\d+\/edit/,         skeleton: null                     },
    { pattern: /\/wallets\/\d+\/?$/,           skeleton: 'M3WalletShowSkeleton'    },
    { pattern: /\/wallets/,                    skeleton: 'M3WalletsSkeleton'       },
    { pattern: /\/categories\/create/,         skeleton: null                     },
    { pattern: /\/categories\/\d+\/edit/,      skeleton: null                     },
    { pattern: /\/categories\/\d+\/?$/,        skeleton: 'M3CategoryShowSkeleton'  },
    { pattern: /\/categories/,                 skeleton: 'M3CategoriesSkeleton'    },
    { pattern: /\/loans/,                      skeleton: 'M3LoansSkeleton'         },
    { pattern: /^\/$|\/dashboard/,             skeleton: 'M3DashboardSkeleton'     },
    { pattern: /\/analytics/,                  skeleton: 'M3AnalyticsSkeleton'     },
    { pattern: /^\/settings\/?$/,              skeleton: 'M3SettingsHubSkeleton'   },
    { pattern: /\/settings|\/profile/,         skeleton: 'M3SettingsSkeleton'      },
    { pattern: /\/chat|\/more|\/search/,       skeleton: null                     },
]

/**
 * Resolve skeleton M3 dari URL pathname. Fallback null agar halaman
 * yang tidak punya padanan M3 tidak menampilkan komposisi yang salah.
 */
function resolveM3SkeletonFromUrl(pathname) {
    if (!pathname) return null
    const match = M3_SKELETON_MAP.find(m => m.pattern.test(pathname))
    return match?.skeleton ?? null
}

const currentSkeleton = computed(() => resolveSkeletonFromUrl(pendingUrl.value))
const currentSkeletonM3 = computed(() => resolveM3SkeletonFromUrl(pendingUrl.value))

// ── Init listener sekali saja ─────────────────────────────────────
function initListeners() {
    if (initialized) return
    initialized = true

    router.on('start', (event) => {
        const visit = event.detail?.visit

        // Abaikan request yang bukan full-page navigation
        if (visit?.preserveState && visit?.preserveUrl) return

        if (finishTimeout) {
            clearTimeout(finishTimeout)
            finishTimeout = null
        }
        if (skeletonTimer.value) {
            clearTimeout(skeletonTimer.value)
            skeletonTimer.value = null
        }

        startedAt = Date.now()
        const destination = visit?.url?.pathname ?? window.location.pathname
        pendingUrl.value  = destination

        // Tunda tampil skeleton selama DELAY_MS (150ms)
        // Jika halaman selesai dimuat sebelum 150ms (misal dari cache Inertia), skeleton tidak pernah muncul
        skeletonTimer.value = setTimeout(() => {
            isLoading.value = true
        }, DELAY_MS)
    })

    const finish = () => {
        if (skeletonTimer.value) {
            clearTimeout(skeletonTimer.value)
            skeletonTimer.value = null
        }

        if (!isLoading.value) {
            // Skeleton belum sempat tampil (load sangat cepat / dari cache)
            return
        }

        const elapsed   = Date.now() - startedAt
        const remaining = MIN_MS - elapsed

        if (remaining > 0) {
            finishTimeout = setTimeout(() => {
                isLoading.value  = false
                finishTimeout    = null
            }, remaining)
        } else {
            isLoading.value = false
        }
    }

    router.on('finish', finish)
    router.on('error',  finish)
}

// ── Composable export ─────────────────────────────────────────────
export function usePageLoading() {
    initListeners()

    return {
        isLoading,
        pendingUrl,
        currentSkeleton,
        currentSkeletonM3,
    }
}
