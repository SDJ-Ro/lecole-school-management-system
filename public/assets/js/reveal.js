// The block keeps observer private to this file
{
    const observer = new IntersectionObserver((entries) =>
    {
        entries.forEach((entry) =>
        {
            if (entry.isIntersecting)
            {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);            // Only animate once
            }
        });
    }, { threshold: 0.15 });

    document.querySelectorAll('[data-reveal]').forEach((item) => observer.observe(item));
}
