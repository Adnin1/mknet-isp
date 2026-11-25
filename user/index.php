<?php
declare(strict_types=1);
// Directory index protection - redirect to selfcare dashboard
header('Location: ../pages/selfcare_dashboard.php', true, 301);
exit;
