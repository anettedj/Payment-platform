<?php
session_start();
session_destroy();
header("Location: /plateforme_paiements/pages/login.php");
exit();
?>