<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/');
}
csrf_check();
logout();
flash('You are logged out.');
redirect('/');
