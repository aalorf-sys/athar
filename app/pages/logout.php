<?php
if (is_post()) { $_SESSION = []; session_regenerate_id(true); }
go(url('home'));
