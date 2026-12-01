<?php
/**
 * includes/footer.php
 * Shared Footer & Script Inclusion Template
 * Forma Wellbeing - COM6011 Web Application Development
 */
?>
    </main><!-- /.main-wrapper -->

    <!-- Site Footer -->
    <footer class="site-footer">
        <div class="footer-container">
            <!-- Footer Branding & Tagline -->
            <div class="footer-brand">
                <a href="index.php" class="brand-logo">
                    <span class="logo-accent">Forma</span> Wellbeing
                </a>
                <p class="footer-tagline">Form before weight. Consistency over intensity.</p>
            </div>

            <!-- Footer Navigation Links -->
            <div class="footer-nav">
                <h4>Quick Links</h4>
                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="exercises.php">Exercises</a></li>
                    <li><a href="blog.php">Blog</a></li>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php if ($_SESSION['role'] === 'PT'): ?>
                            <li><a href="workout_plans.php">Workout Plans</a></li>
                            <li><a href="assign_plan.php">Assign Plan</a></li>
                        <?php else: ?>
                            <li><a href="my_regime.php">My Regime</a></li>
                        <?php endif; ?>
                    <?php else: ?>
                        <li><a href="login.php">Log In</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Academic & Copyright Metadata -->
            <div class="footer-info">
                <h4>Project Info</h4>
                <p>COM6011: Web Application Development</p>
                <p>&copy; <?= date('Y'); ?> Forma Wellbeing. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Main Custom JavaScript (Local Asset) -->
    <script src="assets/js/main.js" defer></script>
</body>
</html>