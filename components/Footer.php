<?php
$authType = $_SESSION['auth_type'] ?? '';
if ($authType === 'staff' || $authType === 'scout'):
?>
        </div><!-- .page-wrap -->
    </main>
    <footer class="foot">
        <div class="foot-center">
            <div>
                <strong>Kalutara District Scout Association</strong>
                <a href="https://kalutarascouts.lk/" target="_blank" rel="noopener">Kalutarascouts.lk</a>
                · © 2026
            </div>
            <div class="foot-credit">
                Developed by Nuwan Jeewantha (ADC Admin, Media/IT), Kalutara
                | Contact: <a href="tel:+94717540800">+94717540800</a>
                Email: <a href="mailto:adc.admin@kalutarascouts.lk">adc.admin@kalutarascouts.lk</a>
            </div>
        </div>
    </footer>
</div><!-- .shell -->
<?php else: ?>
<footer class="auth-foot">
    <div>
        <strong>Kalutara District Scout Association</strong>
        <a href="https://kalutarascouts.lk/" target="_blank" rel="noopener">Kalutarascouts.lk</a>
        · © 2026
    </div>
    <div>
        Developed by Nuwan Jeewantha (ADC Admin, Media/IT), Kalutara
        | Contact: <a href="tel:+94717540800">+94717540800</a>
        Email: <a href="mailto:adc.admin@kalutarascouts.lk">adc.admin@kalutarascouts.lk</a>
    </div>
</footer>
<?php endif; ?>
