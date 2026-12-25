// Sends the event named by data-owlee-event when a link is clicked or a form is
// submitted. window.owleeEvent is missing outside production, for logged-in
// admins and when the tracker is blocked.
function track(element, details = {}) {
    if (! element) {
        return;
    }

    window.owleeEvent?.(element.dataset.owleeEvent, {
        ...JSON.parse(element.dataset.owleeData ?? '{}'),
        ...details,
    });
}

document.addEventListener('click', ({ target }) => {
    track(target.closest('a[data-owlee-event]'));
});

document.addEventListener('submit', ({ target }) => {
    track(target.closest('form[data-owlee-event]'), {
        photos: new FormData(target).getAll('photo_ids[]').length,
    });
});
