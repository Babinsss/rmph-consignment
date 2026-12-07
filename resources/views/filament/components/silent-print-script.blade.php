<script>
    window.printStockRequestForm = window.printStockRequestForm || function (url) {
        let frame = document.getElementById('hiddenRisPrintFrame');
        if (!frame) {
            frame = document.createElement('iframe');
            frame.id = 'hiddenRisPrintFrame';
            frame.style.cssText = 'position:fixed;width:0;height:0;border:0;opacity:0;pointer-events:none;';
            document.body.appendChild(frame);
        }

        frame.onload = function () {
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (error) {
                window.open(url, '_blank');
            }
        };

        const separator = url.includes('?') ? '&' : '?';
        frame.src = url + separator + '_t=' + Date.now();
    };
</script>
