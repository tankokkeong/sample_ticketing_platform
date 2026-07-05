</main>
<footer class="bg-dark text-white text-center py-3 mt-4">
    <div class="container">
        <p class="mb-0">&copy; <?php echo date('Y'); ?> TAR UMT Campus Event Booking System. All rights reserved.</p>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?php echo isset($isAdminPage) && $isAdminPage ? '../' : ''; ?>assets/js/main.js"></script>
</body>
</html>