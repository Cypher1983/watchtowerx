import { ref, computed, watch, onMounted } from 'vue';
import { usePage, router } from '@inertiajs/vue3';

/**
 * Theme Composable
 * 
 * Provides reactive theme management functionality following WatchTowerX patterns.
 * Handles theme switching, persistence, and auto theme detection based on system preference.
 */
export function useTheme() {
    // Get theme data from Inertia shared props
    const page = usePage();
    const themeData = computed(() => page.props.theme || {});
    
    // Current active theme (reactive) - uses effective theme logic
    const currentTheme = computed({
        get: () => getEffectiveTheme(),
        set: (value) => {
            // This is handled by the server response
        }
    });
    const themeOptions = computed(() => themeData.value.options || []);
    const defaultTheme = computed(() => themeData.value.default || 'dark');
    
    // Loading state for theme updates
    const isUpdating = ref(false);
    
    // System preference detection for 'auto' theme
    const systemPrefersDark = ref(false);
    
    // Local storage key for theme persistence
    const THEME_STORAGE_KEY = 'watchtowerx_theme_preference';
    
    /**
     * Detect system color scheme preference
     */
    const detectSystemPreference = () => {
        if (typeof window === 'undefined') return;
        
        const darkModeQuery = window.matchMedia('(prefers-color-scheme: dark)');
        systemPrefersDark.value = darkModeQuery.matches;
        
        // Listen for system preference changes
        darkModeQuery.addEventListener('change', (e) => {
            systemPrefersDark.value = e.matches;
            applyTheme(resolvedTheme.value);
        });
    };
    
    /**
     * Load theme preference from localStorage
     */
    const loadThemeFromStorage = () => {
        if (typeof window === 'undefined') return null;
        
        try {
            const stored = localStorage.getItem(THEME_STORAGE_KEY);
            return stored ? JSON.parse(stored) : null;
        } catch (error) {
            console.warn('Failed to load theme from localStorage:', error);
            return null;
        }
    };
    
    /**
     * Save theme preference to localStorage
     */
    const saveThemeToStorage = (theme) => {
        if (typeof window === 'undefined') return;
        
        try {
            localStorage.setItem(THEME_STORAGE_KEY, JSON.stringify(theme));
        } catch (error) {
            console.warn('Failed to save theme to localStorage:', error);
        }
    };
    
    /**
     * Get the effective theme preference (prioritizing localStorage for guests, server for authenticated users)
     */
    const getEffectiveTheme = () => {
        const user = page.props.auth?.user;
        const storedTheme = loadThemeFromStorage();
        
        // For authenticated users, use server preference if available, otherwise stored preference
        if (user) {
            return themeData.value.current || storedTheme || defaultTheme.value;
        }
        
        // For guest users, use stored preference or default
        return storedTheme || defaultTheme.value;
    };
    
    /**
     * Resolve the actual theme to apply (handles 'auto' preference)
     */
    const resolvedTheme = computed(() => {
        if (currentTheme.value === 'auto') {
            return systemPrefersDark.value ? 'dark' : 'light';
        }
        return currentTheme.value;
    });
    
    /**
     * Get theme class for the document
     */
    const themeClass = computed(() => `theme-${resolvedTheme.value}`);
    
    /**
     * Check if current theme is dark
     */
    const isDark = computed(() => resolvedTheme.value === 'dark');
    
    /**
     * Check if current theme is light
     */
    const isLight = computed(() => resolvedTheme.value === 'light');
    
    /**
     * Check if theme is set to auto
     */
    const isAuto = computed(() => currentTheme.value === 'auto');
    
    /**
     * Get theme icon identifier
     */
    const getThemeIcon = (theme) => {
        const iconMap = {
            'dark': 'moon',
            'light': 'sun',
            'grey': 'squares',
            'auto': 'computer',
        };
        return iconMap[theme] || 'palette';
    };
    
    /**
     * Current theme icon
     */
    const currentThemeIcon = computed(() => getThemeIcon(currentTheme.value));
    
    /**
     * Apply theme to DOM
     */
    const applyTheme = (theme) => {
        if (typeof document === 'undefined') return;
        
        // Remove all theme classes
        document.documentElement.classList.remove('theme-dark', 'theme-light', 'theme-grey');
        
        // Add current theme class
        document.documentElement.classList.add(`theme-${theme}`);
        
        // Update data attribute for CSS targeting
        document.documentElement.setAttribute('data-theme', theme);
        
        // For Tailwind dark mode class strategy
        if (theme === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    };
    
    /**
     * Update user's theme preference
     */
    const updateTheme = async (newTheme) => {
        if (isUpdating.value) return;
        if (!themeOptions.value.find(opt => opt.value === newTheme)) {
            console.error('Invalid theme:', newTheme);
            return;
        }
        
        isUpdating.value = true;
        
        // Save to localStorage immediately for instant persistence
        saveThemeToStorage(newTheme);
        
        // Apply theme immediately for instant feedback
        applyTheme(newTheme === 'auto' 
            ? (systemPrefersDark.value ? 'dark' : 'light')
            : newTheme
        );
        
        // Try to update server-side preference for authenticated users
        const user = page.props.auth?.user;
        if (user) {
            try {
                await router.patch(route('settings.update-theme'), 
                    { theme: newTheme },
                    {
                        preserveScroll: true,
                        preserveState: false, // Changed to false to get updated props
                        onSuccess: () => {
                            isUpdating.value = false;
                        },
                        onError: (errors) => {
                            // Keep localStorage value on server error
                            isUpdating.value = false;
                            console.error('Failed to update theme on server:', errors);
                        },
                    }
                );
            } catch (error) {
                // Keep localStorage value on exception
                isUpdating.value = false;
                console.error('Theme update exception:', error);
            }
        } else {
            // For guest users, just update localStorage
            isUpdating.value = false;
        }
    };
    
    /**
     * Toggle between dark and light themes
     */
    const toggleTheme = () => {
        const newTheme = isDark.value ? 'light' : 'dark';
        updateTheme(newTheme);
    };
    
    /**
     * Set theme to dark
     */
    const setDark = () => updateTheme('dark');
    
    /**
     * Set theme to light
     */
    const setLight = () => updateTheme('light');
    
    /**
     * Set theme to auto (system preference)
     */
    const setAuto = () => updateTheme('auto');
    
    /**
     * Get theme option details
     */
    const getThemeOption = (theme) => {
        return themeOptions.value.find(opt => opt.value === theme);
    };
    
    /**
     * Get current theme option details
     */
    const currentThemeOption = computed(() => {
        return getThemeOption(currentTheme.value);
    });
    
    // Watch for resolved theme changes and apply them
    watch(resolvedTheme, (newTheme) => {
        applyTheme(newTheme);
    });
    
    // Watch for theme changes from server (after updates)
    watch(() => themeData.value.current, (newTheme) => {
        if (newTheme) {
            const resolved = newTheme === 'auto' 
                ? (systemPrefersDark.value ? 'dark' : 'light')
                : newTheme;
            applyTheme(resolved);
        }
    });
    
    // Initialize on mount
    onMounted(() => {
        detectSystemPreference();
        
        // Load theme from localStorage and apply it
        const storedTheme = loadThemeFromStorage();
        if (storedTheme) {
            applyTheme(storedTheme === 'auto' 
                ? (systemPrefersDark.value ? 'dark' : 'light')
                : storedTheme
            );
        } else {
            // Apply default theme if no stored preference
            applyTheme(resolvedTheme.value);
        }
    });
    
    return {
        // State
        currentTheme,
        resolvedTheme,
        themeOptions,
        defaultTheme,
        isUpdating,
        systemPrefersDark,
        
        // Computed
        themeClass,
        isDark,
        isLight,
        isAuto,
        currentThemeIcon,
        currentThemeOption,
        
        // Methods
        updateTheme,
        toggleTheme,
        setDark,
        setLight,
        setAuto,
        getThemeIcon,
        getThemeOption,
    };
}
