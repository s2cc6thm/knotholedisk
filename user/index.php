<?php
include('../includes/common.php');
if ($islogin2) {
    header('Location: user_center.php', true, 302);
} else {
    header('Location: login.php', true, 302);
}
exit;
