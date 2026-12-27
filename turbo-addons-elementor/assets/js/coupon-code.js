document.addEventListener("DOMContentLoaded", function () {

    function copyTextToClipboard(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).then(() => true).catch(() => false);
        } else {
            const textarea = document.createElement("textarea");
            textarea.value = text;
            textarea.style.position = "fixed";
            textarea.style.left = "-9999px";
            textarea.setAttribute("readonly", "");
            document.body.appendChild(textarea);
            textarea.select();
            try {
                document.execCommand("copy");
                document.body.removeChild(textarea);
                return Promise.resolve(true);
            } catch (err) {
                document.body.removeChild(textarea);
                return Promise.resolve(false);
            }
        }
    }

    // Delegated, so it works for buttons that are on the page from the start and for ones added later.
    document.addEventListener("click", async (event) => {
        const copyBtn = event.target.closest && event.target.closest(".trad_copy_button_text");
        if (!copyBtn || copyBtn.classList.contains('active')) return;

        const copiedText = copyBtn.getAttribute('data-copied') || 'COPIED';
        let code = '';

        if (copyBtn.getAttribute('data-target') === '3') {
            code = copyBtn.getAttribute('data-code') || '';
        } else {
            const codeElement = copyBtn.closest('.trad-coupon-code-inner')?.querySelector('.trad-coupon-code');
            code = codeElement?.textContent?.trim() || '';
        }

        if (!code) return;

        const originalText = copyBtn.textContent;
        copyBtn.classList.add('active');

        if (await copyTextToClipboard(code)) {
            copyBtn.textContent = copiedText;
            setTimeout(() => {
                copyBtn.textContent = originalText;
                copyBtn.classList.remove('active');
            }, 3000);
        } else {
            copyBtn.classList.remove('active');
        }
    });
});
