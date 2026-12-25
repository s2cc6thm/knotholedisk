$(document).ready(function(){
    $('#emailConfigForm').on('submit', function(e){
        e.preventDefault();
        var submitBtn = $(this).find('button[type="submit"]');
        var originalText = submitBtn.html();
        
        submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 保存中...');
        
        $.ajax({
            type: 'POST',
            url: 'set_email.php',
            data: $(this).serialize() + '&action=save_config',
            dataType: 'json',
            success: function(response) {
                if(response.code === 0){
                    layer.msg(response.msg, {icon: 1});
                } else {
                    layer.msg(response.msg, {icon: 2});
                }
                submitBtn.prop('disabled', false).html(originalText);
            },
            error: function() {
                layer.msg('网络错误，请稍后重试', {icon: 2});
                submitBtn.prop('disabled', false).html(originalText);
            }
        });
    });
    
    $('#testForm').on('submit', function(e){
        e.preventDefault();
        var testEmail = $(this).find('input[name="test_email"]').val();
        
        if(!testEmail){
            layer.msg('请输入测试邮箱地址', {icon: 2});
            return;
        }
        
        var submitBtn = $(this).find('button[type="submit"]');
        var originalText = submitBtn.html();
        
        submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 发送中...');
        
        $.ajax({
            type: 'POST',
            url: 'set_email.php',
            data: {action: 'test_email', test_email: testEmail, csrf_token: $('#emailConfigForm input[name="csrf_token"]').val()},
            dataType: 'json',
            success: function(response) {
                if(response.code === 0){
                    layer.msg(response.msg, {icon: 1});
                } else {
                    layer.msg('发送失败: ' + response.msg, {icon: 2});
                }
                submitBtn.prop('disabled', false).html(originalText);
            },
            error: function() {
                layer.msg('网络错误，请稍后重试', {icon: 2});
                submitBtn.prop('disabled', false).html(originalText);
            }
        });
    });
});

function cleanupCodes() {
    var days = $('#cleanupDays').val();
    
    layer.confirm('确定要清理 '+days+' 天前的过期验证码记录吗？', {icon: 3, title:'提示'}, function(index){
        $.ajax({
            type: 'POST',
            url: 'set_email.php',
            data: {action: 'cleanup_codes', days: days, csrf_token: $('#emailConfigForm input[name="csrf_token"]').val()},
            dataType: 'json',
            success: function(response) {
                if(response.code === 0){
                    layer.msg(response.msg, {icon: 1}, function(){
                        location.reload();
                    });
                } else {
                    layer.msg('清理失败: ' + response.msg, {icon: 2});
                }
            },
            error: function() {
                layer.msg('网络错误，请稍后重试', {icon: 2});
            }
        });
        layer.close(index);
    });
}
