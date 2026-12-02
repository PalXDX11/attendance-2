<script src="../assets/scrollspy.js"></script>
<script>
    document.querySelectorAll('.quick-actions-dropdown a').forEach(function (link) {
        link.addEventListener('click', function () {
            var menu = link.closest('.quick-actions-menu');
            if (menu) menu.open = false;
        });
    });

    document.addEventListener('click', function (event) {
        document.querySelectorAll('.quick-actions-menu[open]').forEach(function (menu) {
            if (!menu.contains(event.target)) menu.open = false;
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            document.querySelectorAll('.quick-actions-menu[open]').forEach(function (menu) {
                menu.open = false;
            });
        }
    });
</script>
</body>
</html>
