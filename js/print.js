// Print button for the results page. The Content-Security-Policy forbids
// inline scripts and `javascript:` URLs, so this lives in its own file.
document.addEventListener('DOMContentLoaded', function () {
    var button = document.getElementById('print-page');

    if (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    }
});
