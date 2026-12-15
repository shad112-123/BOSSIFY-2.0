<?php
require __DIR__ . '/core/bootstrap.php';

redirect(user() ? 'modules/dashboard/index.php' : 'modules/auth/login.php');
