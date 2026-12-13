// Replacement for Bootstrap Package's bootstrap.smoothscroll.js.
window.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('a[href*="#"]').forEach((link) => {
        link.addEventListener('click', (event) => {
            // Gallery page links share the content anchor but change the query.
            if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
                || !link.hash || link.origin !== location.origin
                || link.pathname !== location.pathname || link.search !== location.search) {
                return;
            }

            const id = link.hash.slice(1);
            const target = document.getElementById(id) || document.getElementsByName(id)[0];
            if (!target) {
                return;
            }

            event.preventDefault();
            let top = target.getBoundingClientRect().top + window.scrollY;
            const navbar = document.querySelector('.navbar-fixed-top');
            if (navbar && top !== 0) {
                top -= navbar.getBoundingClientRect().height;
            }
            target.setAttribute('tabindex', '-1');
            target.focus({ preventScroll: true });
            window.scroll({ top, behavior: 'smooth' });
        });
    });

    const scrollTop = document.querySelector('.scroll-top');
    if (scrollTop) {
        scrollTop.addEventListener('click', () => scrollTop.blur());
        const updateVisibility = () => scrollTop.classList.toggle('scroll-top-visible', window.scrollY > 300);
        window.addEventListener('scroll', updateVisibility);
        updateVisibility();
    }
});
