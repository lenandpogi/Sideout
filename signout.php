<?php
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('index.php');
}
csrf_ok();
sign_out();
flash('ok', 'You are signed out.');
go('index.php');
