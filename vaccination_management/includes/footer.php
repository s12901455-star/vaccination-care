<?php if (is_logged_in()): ?>
        </main>
        <footer class="main-footer text-center text-muted py-3 small">
            &copy; <?php echo date('Y'); ?> <?php echo e(APP_NAME); ?>. <?php echo e(APP_TAGLINE); ?>
        </footer>
    </div><!-- /.main-content -->
</div><!-- /.wrapper -->
<?php else: ?>
</main>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/app.js?v=20261129-mobi"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/animations.js?v=20261129-mobi"></script>
<?php if (isset($extra_js)) echo $extra_js; ?>
</body>
</html>