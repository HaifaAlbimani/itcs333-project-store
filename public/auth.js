let errorMsg = document.getElementById('error-msg');
let loginForm = document.getElementById('login-form');
let regForm = document.getElementById('register-form');

function setError(message){
    if(errorMsg)
        errorMsg.textContent= message || '';
}

function formatValidationFields(fields){
    if(fields && fields.username){
        return 'Username: '+fields.username;
    }
    else if (fields && fields.password){
        return 'Password: '+ fields.password;
    }
    else
        return 'Please check your input';
}

if(loginForm){
    loginForm.addEventListener('submit', function(e){
        e.preventDefault();
        setError('');
        
        let username = document.getElementById('username').value.trim();
        let password = document.getElementById('password').value;

        apiFetch('/api/auth/login' ,{
            method:'POST',
            headers:{'Content-Type': 'application/json'},
            credentials :'same-origin',
            body: JSON.stringify({ username , password})
        }) .then(function(res){
            if(!res) return;
            res.json().then(function(data){
                if(res.status===200){
                    window.location.href= '../index.html';

                }
                else if (res.status===422){
                    setError(formatValidationFields(data.fields))
                }
                else
                    setError('Invalid username or password')
            });
        });

    }) ;
}
if (regForm){
    regForm.addEventListener('submit',function(e){
        e.preventDefault();
        setError('');

        let username= document.getElementById('username').value.trim();
        let password = document.getElementById('password').value;

        apiFetch('/api/auth/register',{
            method:'POST',
            headers:{'Content-Type':'application/json'},
            credentials: 'same-origin',
            body: JSON.stringify({username,password})
        }).then(function(res){
            if(!res)
                return;

            res.json().then(function(data){
                if(res.status===200|| res.status===201){
                    window.location.href='login.html';
                }
                else if(res.status===422)
                    setError(formatValidationFields(data.fields))
                else
                    setError('Registration failed.')
            })
        })
    })

}

