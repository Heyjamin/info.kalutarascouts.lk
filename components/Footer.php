<?php
$authType = $_SESSION['auth_type'] ?? '';
if ($authType === 'staff' || $authType === 'scout'):
?>
        </div><!-- .page-wrap -->
    </main>
    <footer class="foot">
        <div><strong><?php echo htmlspecialchars(function_exists('brand_org_name') ? brand_org_name() : 'Kalutara District Scout Association', ENT_QUOTES, 'UTF-8'); ?></strong> · Scouts Data Portal</div>
        <div>
            <a href="<?php echo htmlspecialchars(defined('WDB_LEADERS_URL') ? WDB_LEADERS_URL : 'https://adm.kalutarascouts.lk', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Leaders app</a>
            ·
            <a href="https://kalutarascouts.lk" target="_blank" rel="noopener">kalutarascouts.lk</a>
        </div>
    </footer>
</div><!-- .shell -->
<?php else: ?>
<footer class="auth-foot">
    <div><?php echo htmlspecialchars(function_exists('brand_org_name') ? brand_org_name() : 'Kalutara District Scout Association', ENT_QUOTES, 'UTF-8'); ?></div>
    <div>
        <a href="<?php echo htmlspecialchars(defined('WDB_LEADERS_URL') ? WDB_LEADERS_URL : 'https://adm.kalutarascouts.lk', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Leaders &amp; warrants</a>
        ·
        <a href="https://kalutarascouts.lk" target="_blank" rel="noopener">District website</a>
    </div>
</footer>
<?php endif; ?>
