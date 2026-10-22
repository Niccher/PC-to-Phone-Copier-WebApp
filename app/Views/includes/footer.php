
            <!-- content -->
            <!-- Footer Start -->
            <footer class="footer">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-md-6">
                            <?php helper('version'); ?>
                            <script>document.write(new Date().getFullYear())</script> © Niccher Inc · <span class="badge bg-secondary">v<?= p2p_version() ?></span>
                        </div>
                        <div class="col-md-6">
                            <div class="text-md-end footer-links d-none d-md-block">
                                <a href="javascript: void(0);">About (v<?= p2p_version() ?>)</a>
                            </div>
                        </div>
                    </div>
                </div>
            </footer>
            <!-- end Footer -->
        </div>
        <!-- ============================================================== -->
        <!-- End Page content -->
        <!-- ============================================================== -->
    </div>
    <!-- END wrapper -->
    <!-- bundle -->
    <script src="<?php echo base_url('assets/js/vendor.min.js')?>"></script>
    <script src="<?php echo base_url('assets/js/app.min.js')?>"></script>
    </body>
</html>
