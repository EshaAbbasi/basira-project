// Dark / Light / System theme toggle
(function () {
    var STORAGE_KEY = 'basira-theme';

    function applyTheme(theme) {
        if (theme === 'system') {
            var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('light', !prefersDark);
        } else if (theme === 'light') {
            document.documentElement.classList.add('light');
        } else {
            document.documentElement.classList.remove('light');
        }
    }

    // Apply on load
    var saved = localStorage.getItem(STORAGE_KEY) || 'dark';
    applyTheme(saved);

    // Listen for system changes
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
        if (localStorage.getItem(STORAGE_KEY) === 'system') {
            applyTheme('system');
        }
    });

    // Expose for settings page
    window.setBasiraTheme = function (theme) {
        localStorage.setItem(STORAGE_KEY, theme);
        applyTheme(theme);
    };
})();
