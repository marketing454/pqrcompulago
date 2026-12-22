const accountCode = document.getElementById('account-token');
if (accountCode) {
    const token = new URLSearchParams(location.hash.slice(1)).get('token');
    if (/^[a-f0-9]{64}$/.test(token ?? '')) {
        accountCode.value = token;
        history.replaceState(null, '', location.pathname + location.search);
    }
    if (/^[a-f0-9]{64}$/.test(accountCode.value)) {
        accountCode.type = 'hidden';
        document.getElementById('account-token-field').hidden = true;
    }
}
