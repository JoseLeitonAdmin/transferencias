{{-- RF-08: Laravel Echo + pusher-js (CDN, igual que el proyecto Subastas) sobre el canal privado del titular. --}}
<script src="https://cdn.jsdelivr.net/npm/pusher-js@8.4.0/dist/web/pusher.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.19.0/dist/echo.iife.js"></script>
<script>
(function () {
    const toast = document.getElementById('toast');
    let timer = null;

    function notify(text) {
        toast.textContent = text;
        toast.style.display = 'block';
        clearTimeout(timer);
        timer = setTimeout(() => toast.style.display = 'none', 5000);   // UI-07: visible 5 s
    }
    const money = v => '$' + Number(v).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    window.DistriBankMoney = money;

    const echo = new Echo({
        broadcaster: 'reverb',
        key: @json(config('distribank.reverb_public.key')),
        wsHost: @json(config('distribank.reverb_public.host')),
        wsPort: @json(config('distribank.reverb_public.port')),
        forceTLS: false,
        enabledTransports: ['ws'],
        authEndpoint: @json(url('/broadcasting/auth')),
        auth: {headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json'}},
    });

    const channel = echo.private('App.Models.User.{{ auth()->id() }}');

    // broadcastAs() personalizado: el prefijo "." evita el namespace por defecto de Echo.
    channel.listen('.BalanceUpdated', d => {
        document.dispatchEvent(new CustomEvent('distribank:BalanceUpdated', {detail: d}));
        document.querySelectorAll('[data-balance="' + d.accountCode + '"]').forEach(el => el.textContent = money(d.balance));   // UI-03
        const verb = d.entryType === 'CREDITO' ? 'Crédito' : 'Débito';
        notify(`${verb} de ${money(d.amount)}` + (d.counterpart ? ` · ${d.counterpart}` : ''));
    });

    channel.listen('.TransferStatusChanged', d => {
        document.dispatchEvent(new CustomEvent('distribank:TransferStatusChanged', {detail: d}));
    });
})();
</script>
