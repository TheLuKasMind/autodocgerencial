<?php
    $EM_MANUTENCAO = 0;

    // 0 = HOSTGATOR
    // 1 = LOCAL
    // Automático: no servidor (Linux, /home...) = 0; no PC (Windows/XAMPP) = 1.
    $DEBUG_LOCAL = (DIRECTORY_SEPARATOR === '\\') ? 1 : 0;

?>