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
    
    // Current active theme (reactive) - synced with page props
    const currentTheme = computed({
        get: () => themeData.value.current || 'dark',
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
        
        // Apply theme immediately for instant feedback
        applyTheme(newTheme === 'auto' 
            ? (systemPrefersDark.value ? 'dark' : 'light')
            : newTheme
        );
        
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
                        // Revert on error
                        applyTheme(resolvedTheme.value);
                        isUpdating.value = false;
                        console.error('Failed to update theme:', errors);
                    },
                }
            );
        } catch (error) {
            // Revert on exception
            applyTheme(resolvedTheme.value);
            isUpdating.value = false;
            console.error('Theme update exception:', error);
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
        applyTheme(resolvedTheme.value);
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
