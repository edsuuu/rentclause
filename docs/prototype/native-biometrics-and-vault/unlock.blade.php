<column class="w-full h-full items-center justify-center gap-4">
    <text>{{ ['locked' => 'Bloqueado', 'denied' => 'Biometria negada', 'open' => 'Aberto', 'signed-out' => 'Entre de novo'][$state] }}</text>
    <button @press="unlock" a11y-label="Desbloquear com biometria">Desbloquear</button>
</column>
