/* Each campaign card runs its own carousel. Single-image cards have no controls. */
$(function () {
    $('.bilai-offer-actions form').on('submit', function () {
        var button = $(this).find('button[type="submit"]');
        if (button.prop('disabled')) return false;
        button.prop('disabled', true).text('Please wait…');
    });

    if (!$.fn.owlCarousel || typeof bilaiOwlWhenNear !== 'function') return;

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    bilaiOwlWhenNear($('.bilai-offer-slider.owl-carousel'), {
        items: 1,
        loop: true,
        margin: 0,
        nav: false,
        dots: true,
        mouseDrag: true,
        touchDrag: true,
        autoplay: !reducedMotion,
        autoplayTimeout: 3000,
        autoplayHoverPause: true,
        smartSpeed: reducedMotion ? 0 : 450
    });
});
