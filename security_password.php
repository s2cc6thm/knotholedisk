<?php

function password_hash_bcrypt($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function password_verify_bcrypt($password, $hash) {
    return password_verify($password, $hash);
}

function is_password_hash($hash) {
    return strpos($hash, '$2y$') === 0 || strpos($hash, '$2a$') === 0;
}

?>