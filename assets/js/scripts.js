document.addEventListener('DOMContentLoaded', function () {
    const financierForms = document.querySelectorAll('.financier-form');
    const backgrounds = [
        'url("../uploads/gestion6.jpg")',
        'url("../Uploads/gestion7.jpg")',
        'url("../Uploads/gestion8.jpg")'
    ];

    financierForms.forEach(form => {
        const randomIndex = Math.floor(Math.random() * backgrounds.length);
        form.style.backgroundImage = backgrounds[randomIndex];
    });
});