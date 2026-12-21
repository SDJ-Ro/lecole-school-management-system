// Prints the server's printable page from a hidden iframe, so this page is never left.
(function ()
{
  'use strict';

  document.addEventListener('click', (event) =>
  {
    const button = event.target.closest('.j-export-pdf');

    if (!button || button.getAttribute('aria-busy') === 'true') return;

    const text  = button.querySelector('.j-export-pdf-text');
    const label = text.textContent;
    let frame   = document.getElementById('j-export-frame');

    if (!frame)
    {
      frame = document.createElement('iframe');
      frame.id = 'j-export-frame';
      frame.className = 'c-export-frame';
      frame.title = 'Printable page';
      document.body.appendChild(frame);
    }

    button.setAttribute('aria-busy', 'true');
    text.textContent = 'Preparing PDF…';

    // If the user was signed out, the frame holds the sign-in page. Reload instead of printing it.
    frame.onload = () =>
    {
      button.removeAttribute('aria-busy');
      text.textContent = label;

      if (!frame.contentDocument.querySelector('.c-print'))
      {
        window.location.reload();
        return;
      }

      frame.contentWindow.print();
    };

    frame.src = button.dataset.url;
  });
})();
