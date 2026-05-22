// Vanilla JS Carousel for Landing Page
(function () {
    var track = document.getElementById('carouselTrack');
    if (!track) return;

    var slides = track.children;
    var totalSlides = slides.length;
    var currentIndex = 0;

    var dots = document.querySelectorAll('.carousel-dot');
    var arrowLeft = document.getElementById('carouselLeft');
    var arrowRight = document.getElementById('carouselRight');
    var ctaBottom = document.getElementById('carouselCta');

    function goTo(index) {
        if (index < 0) index = 0;
        if (index >= totalSlides) index = totalSlides - 1;
        currentIndex = index;
        track.style.transform = 'translateX(-' + (currentIndex * 100) + '%)';
        updateUI();
    }

    function updateUI() {
        // Dots
        dots.forEach(function (dot, i) {
            dot.classList.toggle('active', i === currentIndex);
        });
        // Arrows
        if (arrowLeft) arrowLeft.classList.toggle('hidden', currentIndex === 0);
        if (arrowRight) arrowRight.classList.toggle('hidden', currentIndex === totalSlides - 1);
        // Bottom CTA
        if (ctaBottom) ctaBottom.style.display = currentIndex === totalSlides - 1 ? 'inline-flex' : 'none';
    }

    // Arrow clicks
    if (arrowLeft) arrowLeft.addEventListener('click', function () { goTo(currentIndex - 1); });
    if (arrowRight) arrowRight.addEventListener('click', function () { goTo(currentIndex + 1); });

    // Dot clicks
    dots.forEach(function (dot, i) {
        dot.addEventListener('click', function () { goTo(i); });
    });

    // Keyboard
    document.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') goTo(currentIndex - 1);
        if (e.key === 'ArrowRight') goTo(currentIndex + 1);
    });

    // Touch swipe
    var touchStartX = 0;
    var touchEndX = 0;
    track.addEventListener('touchstart', function (e) {
        touchStartX = e.changedTouches[0].screenX;
    }, { passive: true });
    track.addEventListener('touchend', function (e) {
        touchEndX = e.changedTouches[0].screenX;
        var diff = touchStartX - touchEndX;
        if (Math.abs(diff) > 50) {
            if (diff > 0) goTo(currentIndex + 1);
            else goTo(currentIndex - 1);
        }
    }, { passive: true });

    // Mouse wheel (horizontal-ish)
    var wheelTimeout;
    track.addEventListener('wheel', function (e) {
        if (wheelTimeout) return;
        if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) {
            e.preventDefault();
            if (e.deltaX > 30) goTo(currentIndex + 1);
            else if (e.deltaX < -30) goTo(currentIndex - 1);
            wheelTimeout = setTimeout(function () { wheelTimeout = null; }, 600);
        }
    }, { passive: false });

    // Init
    updateUI();
})();
