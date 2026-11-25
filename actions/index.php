<?php
declare(strict_types=1);
// Directory index protection - redirect to home page
header('Location: ../index.php', true, 301);
exit;
