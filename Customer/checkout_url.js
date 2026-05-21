fetch('create_checkout_session.php', {
  method: 'POST',
  body: JSON.stringify({ amount: totalAmount }),
  headers: { 'Content-Type': 'application/json' }
})
.then(res => res.json())
.then(data => {
   window.location.href = data.data.attributes.checkout_url; // redirect to new session
});
