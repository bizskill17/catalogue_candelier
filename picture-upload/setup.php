<?php
// The upload key is now made on the Settings page of the website (Admin login).
header('Cache-Control: no-store');
header('Location: ../settings', true, 303);
