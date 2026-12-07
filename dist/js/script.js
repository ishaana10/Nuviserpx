function start_loader() {
    $('body').append('<div id="preloader"><div class="loader-holder"><div></div><div></div><div></div><div></div>');
}

function end_loader() {
    // More than one loader can be open at once (a page script and the generic form handler both start one on submit,
    // and every copy shares the id), so clear all of them; an id selector would only reach the first.
    $('[id="preloader"]').fadeOut('fast', function() {
        $(this).remove();
    });
}

window.alert_toast = function($msg = 'TEST', $bg = 'success', $pos = '') {
    var Toast = Swal.mixin({
        toast: true,
        position: $pos || 'top',
        showConfirmButton: false,
        timer: 3500
    });
    Toast.fire({
        icon: $bg,
        title: $msg
    });
};

window.viewer_modal = function($src = ''){
    start_loader();
    var t = $src.split('.');
    t = t[1];
    if(t =='mp4'){
      var view = $("<video src='"+$src+"' controls autoplay></video>");
    }else{
      var view = $("<img src='"+$src+"' />");
    }
    $('#viewer_modal .modal-content video,#viewer_modal .modal-content img').remove();
    $('#viewer_modal .modal-content').append(view);
    $('#viewer_modal').modal({
            show:true,
            backdrop:'static',
            keyboard:false,
            focus:true
          });
    end_loader();
};

window.uni_modal = function($title = '' , $url='',$size=""){
    start_loader();
    var targetUrl = $url;
    if(typeof _base_url_ !== 'undefined' && !targetUrl.startsWith('http://') && !targetUrl.startsWith('https://') && !targetUrl.startsWith('/')){
        if(!targetUrl.startsWith('admin/')){
            targetUrl = _base_url_ + 'admin/' + targetUrl;
        } else {
            targetUrl = _base_url_ + targetUrl;
        }
    }
    $.ajax({
        url: targetUrl,
        error: err => {
            console.log(err);
            alert("An error occurred loading the modal form.");
            end_loader();
        },
        success: function(resp){
            if(resp){
                $('#uni_modal .modal-title').html($title);
                $('#uni_modal .modal-body').html(resp);
                var dialogClass = "modal-dialog modal-dialog-centered modal-dialog-scrollable ";
                if($size === 'mid-large' || $size === 'large' || $size === 'modal-lg'){
                    dialogClass += "modal-lg";
                } else if($size === 'extra-large' || $size === 'modal-xl'){
                    dialogClass += "modal-xl";
                } else if($size === 'small' || $size === 'modal-sm'){
                    dialogClass += "modal-sm";
                } else if($size != ''){
                    dialogClass += $size;
                } else {
                    dialogClass += "modal-md";
                }
                $('#uni_modal .modal-dialog').removeAttr("class").addClass(dialogClass);
                $('#uni_modal').modal({
                  show: true,
                  backdrop: 'static',
                  keyboard: false,
                  focus: true
                });
                end_loader();
            }
        }
    });
};

window._conf = function($msg='',$func='',$params = []){
   $('#confirm_modal #confirm').attr('onclick',$func+"("+$params.join(',')+")");
   $('#confirm_modal .modal-body').html($msg);
   $('#confirm_modal').modal('show');
};

// App-styled replacement for window.confirm(): nvConfirm('Delete this?', function () { ... }).
// The message is plain text (escaped); the callback runs only when the person presses Continue.
window.nvConfirm = function (msg, onYes) {
    window.__nvConfirmYes = function () {
        $('#confirm_modal').modal('hide');
        if (typeof onYes === 'function') { onYes(); }
    };
    _conf($('<div>').text(String(msg)).html().replace(/\n/g, '<br>'), '__nvConfirmYes', []);
};

// App-styled replacement for window.prompt(): nvPrompt('Reason?', 'default', function (value) { ... }).
// The message is plain text (escaped); the callback runs only when the person presses OK, with what they typed.
// Cancelling, closing or pressing Escape does nothing. Works where the browser would drop a native prompt silently.
window.nvPrompt = function (msg, def, onOk, opts) {
    opts = opts || {};
    var $m = $('#nv_prompt_modal');
    if (!$m.length) {
        $m = $('<div class="modal fade" id="nv_prompt_modal" tabindex="-1" role="dialog" aria-modal="true"><div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content rounded-0">' +
            '<div class="modal-header"><h5 class="modal-title">Please confirm</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>' +
            '<form id="nv_prompt_form"><div class="modal-body"><label for="nv_prompt_input" class="font-weight-bold small" id="nv_prompt_label"></label><input type="text" class="form-control rounded-0" id="nv_prompt_input" autocomplete="off"><div class="text-danger small mt-1" id="nv_prompt_error" role="alert" style="display:none"></div></div>' +
            '<div class="modal-footer py-2"><button type="submit" class="btn btn-sm btn-primary rounded-0">OK</button><button type="button" class="btn btn-sm btn-secondary rounded-0" data-dismiss="modal">Cancel</button></div></form>' +
            '</div></div></div>').appendTo('body');
    }
    $('#nv_prompt_label').html($('<div>').text(String(msg)).html().replace(/\n/g, '<br>'));
    $('#nv_prompt_input').val(def == null ? '' : String(def));
    $('#nv_prompt_error').hide().text('');
    $('#nv_prompt_form').off('submit').on('submit', function (e) {
        e.preventDefault();
        var v = $('#nv_prompt_input').val();
        // A required prompt stays open and says what is missing, instead of closing and doing nothing.
        if (opts.required && String(v).trim() === '') {
            $('#nv_prompt_error').text(typeof opts.required === 'string' ? opts.required : 'Please enter an answer.').show();
            $('#nv_prompt_input').trigger('focus');
            return;
        }
        // Run the callback once the dialog has closed, so a follow-up dialog does not collide with it.
        $m.one('hidden.bs.modal', function () { if (typeof onOk === 'function') { onOk(v); } });
        $m.modal('hide');
    });
    $m.off('shown.bs.modal').on('shown.bs.modal', function () { $('#nv_prompt_input').trigger('focus').select(); });
    $m.modal('show');
};

$(document).ready(function() {
    // Login
    $('#login-frm').submit(function(e) {
        e.preventDefault()
        start_loader()
        if ($('.err_msg').length > 0)
            $('.err_msg').remove()
        $.ajax({
            url: _base_url_ + 'classes/Login.php?f=login',
            method: 'POST',
            data: $(this).serialize(),
            error: err => {
                console.log(err)

            },
            success: function(resp) {
                if (resp) {
                    resp = JSON.parse(resp)
                    if (resp.status == 'success') {
                        location.replace(_base_url_ + 'admin');
                    } else if (resp.status == 'incorrect') {
                        var _frm = $('#login-frm')
                        var _msg = "<div class='alert alert-danger text-white err_msg'><i class='fa fa-exclamation-triangle'></i> Incorrect username or password</div>"
                        _frm.prepend(_msg)
                        _frm.find('input').addClass('is-invalid')
                        $('[name="username"]').focus()
                    } else if (resp.status == 'notverified') {
                        var _frm = $('#login-frm')
                        var _msg = "<div class='alert alert-danger text-white err_msg'><i class='fa fa-exclamation-triangle'></i> Your Account is not yet verified.</div>"
                        _frm.prepend(_msg)
                        _frm.find('input').addClass('is-invalid')
                        $('[name="username"]').focus()
                    }
                    end_loader()
                }
            }
        })
    })
    $('#clogin-frm').submit(function(e) {
        e.preventDefault()
        start_loader()
        if ($('.err_msg').length > 0)
            $('.err_msg').remove()
        $.ajax({
            url: _base_url_ + 'classes/Login.php?f=clogin',
            method: 'POST',
            data: $(this).serialize(),
            error: err => {
                console.log(err)
                alert_toast("An error occured", 'danger')
                end_loader()
            },
            success: function(resp) {
                if (resp) {
                    resp = JSON.parse(resp)
                    if (resp.status == 'success') {
                        location.replace(_base_url_);
                    } else if (resp.status == 'incorrect') {
                        var _frm = $('#clogin-frm')
                        var _msg = "<div class='alert alert-danger text-white err_msg'><i class='fa fa-exclamation-triangle'></i> Incorrect code or password</div>"
                        _frm.prepend(_msg)
                        _frm.find('input').addClass('is-invalid')
                        $('[name="username"]').focus()
                    }
                }
                end_loader()
            }
        })
    })

    //user login
    $('#slogin-frm').submit(function(e) {
            e.preventDefault()
            start_loader()
            if ($('.err_msg').length > 0)
                $('.err_msg').remove()
            $.ajax({
                url: _base_url_ + 'classes/Login.php?f=slogin',
                method: 'POST',
                data: $(this).serialize(),
                error: err => {
                    console.log(err)

                },
                success: function(resp) {
                    if (resp) {
                        resp = JSON.parse(resp)
                        if (resp.status == 'success') {
                            location.replace(_base_url_ + 'student');
                        } else if (resp.status == 'incorrect') {
                            var _frm = $('#slogin-frm')
                            var _msg = "<div class='alert alert-danger text-white err_msg'><i class='fa fa-exclamation-triangle'></i> Incorrect username or password</div>"
                            _frm.prepend(_msg)
                            _frm.find('input').addClass('is-invalid')
                            $('[name="username"]').focus()
                        }
                        end_loader()
                    }
                }
            })
        })
        // System Info
    $('#system-frm').submit(function(e) {
        e.preventDefault()
            // start_loader()
        if ($('.err_msg').length > 0)
            $('.err_msg').remove()
        $.ajax({
            url: _base_url_ + 'classes/SystemSettings.php?f=update_settings',
            data: new FormData($(this)[0]),
            cache: false,
            contentType: false,
            processData: false,
            method: 'POST',
            type: 'POST',
            success: function(resp) {
                if (resp == 1) {
                    // alert_toast("Data successfully saved",'success')
                    location.reload()
                } else {
                    $('#msg').html('<div class="alert alert-danger err_msg">An Error occured</div>')
                    end_load()
                }
            }
        })
    })
})