<?php
// The sidebar link "Shop cookies" in includes/header.php points here.
// Track A built this content as cookies.php, so send visitors there.
header('Location: cookies.php', true, 302);
exit;
