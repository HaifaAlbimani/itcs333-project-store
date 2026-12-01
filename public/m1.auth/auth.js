const errorMsg = document.getElementById('error-msg');
const loginForm =document.getElementById('login-form');
const registerForm=document.getElementById('register-form');

function setError(message){
    if(errorMsg){
        errorMsg.textContent= message || "";
    }
}

function formatValidationFields(fields){
   if(fields && fields.username){
    return "Username: "+fields.username;
   }
   else if(fields && fields.password){
    return 'Password: '+ fields.password;
   }
   else
   return'Please check your input';
}

if(loginForm){
    loginForm.addEventListener('submit',function(e){
        e.preventDefault();
        setError('');
        const username = document.getElementById('username').value.trim();
        const passworrd = document.getElementById('password').value;
        apiFetch('/api/auth/login', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({ username, password })
       }).then(function (res) {
          if (!res) return;

          res.json().then(function(data){
            i
          })
    
}