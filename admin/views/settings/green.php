<?php 
            $green_label_porn = explode(',', $conf['green_label_porn']);
            $green_label_terrorism = explode(',', $conf['green_label_terrorism']);
        ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-shield"></i> 内容安全检测配置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">图片违规检测</label>
                            <select class="form-control" name="green_check" id="green_check" default="<?php echo $conf['green_check']?>">
                                <option value="0">关闭</option>
                                <option value="1">阿里云内容安全接口</option>
                                <option value="2">腾讯云内容安全接口</option>
                            </select>
                            <span class="help-text">选择内容安全检测服务提供商</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">图片检测访问网址</label>
                            <input type="text" name="apiurl" value="<?php echo htmlspecialchars($conf['apiurl']); ?>" class="form-control" placeholder="不填写则默认使用当前网址"/>
                            <span class="help-text">图片检测时云服务商访问本站的网址，不填写则默认使用当前网址</span>
                        </div>
                    </div>

                    
                    <div id="green_aliyun" class="provider-config" style="<?php echo $conf['green_check']!='1'?'display:none;':''; ?>">
                        <div class="config-section">
                            <h4><i class="fa fa-cloud"></i> 阿里云配置</h4>
                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">阿里云AccessKey Id</label>
                                    <input type="text" name="aliyun_ak" value="<?php echo htmlspecialchars($conf['aliyun_ak']); ?>" class="form-control"/>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">阿里云AccessKey Secret</label>
                                    <input type="text" name="aliyun_sk" value="<?php echo htmlspecialchars($conf['aliyun_sk']); ?>" class="form-control"/>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">图片检测接入区域</label>
                                    <select class="form-control" name="green_check_region" default="<?php echo $conf['green_check_region']?>">
                                        <option value="cn-beijing">华北2（北京）</option>
                                        <option value="cn-shanghai">华东2（上海）</option>
                                        <option value="cn-shenzhen">华南1（深圳）</option>
                                        <option value="ap-southeast-1">新加坡</option>
                                        <option value="us-west-1">美西</option>
                                    </select>
                                    <span class="help-text">选择一个离本站服务器最近的区域以提升检测速度</span>
                                </div>
                            </div>

                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">图片智能鉴黄</label>
                                    <select class="form-control" name="green_check_porn" id="green_check_porn" default="<?php echo $conf['green_check_porn']?>">
                                        <option value="0">关闭</option>
                                        <option value="1">开启</option>
                                    </select>
                                </div>
                            </div>

                            <div id="green_check_porn_" class="checkbox-config" style="<?php echo $conf['green_check_porn']!=1?'display:none;':''; ?>">
                                <label class="form-label">图片智能鉴黄屏蔽类型</label>
                                <div class="checkbox-group">
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="green_label_porn[]" value="porn" <?php echo in_array('porn',$green_label_porn)?'checked':null;?>>
                                        <span class="checkmark">色情图片（porn）</span>
                                    </label>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="green_label_porn[]" value="sexy" <?php echo in_array('sexy',$green_label_porn)?'checked':null;?>>
                                        <span class="checkmark">性感图片（sexy）</span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">图片暴恐涉政识别</label>
                                    <select class="form-control" name="green_check_terrorism" id="green_check_terrorism" default="<?php echo $conf['green_check_terrorism']?>">
                                        <option value="0">关闭</option>
                                        <option value="1">开启</option>
                                    </select>
                                </div>
                            </div>

                            <div id="green_check_terrorism_" class="checkbox-config" style="<?php echo $conf['green_check_terrorism']!=1?'display:none;':''; ?>">
                                <label class="form-label">图片暴恐涉政识别屏蔽类型</label>
                                <div class="checkbox-group">
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="bloody" <?php echo in_array('bloody',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">血腥（bloody）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="explosion" <?php echo in_array('explosion',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">爆炸烟光（explosion）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="outfit" <?php echo in_array('outfit',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">特殊装束（outfit）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="logo" <?php echo in_array('logo',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">特殊标识（logo）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="weapon" <?php echo in_array('weapon',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">武器（weapon）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="politics" <?php echo in_array('politics',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">涉政（politics）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="violence" <?php echo in_array('violence',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">打斗（violence）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="crowd" <?php echo in_array('crowd',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">聚众（crowd）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="parade" <?php echo in_array('parade',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">游行（parade）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="carcrash" <?php echo in_array('carcrash',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">车祸现场（carcrash）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="flag" <?php echo in_array('flag',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">旗帜（flag）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="location" <?php echo in_array('location',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">地标（location）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="drug" <?php echo in_array('drug',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">涉毒（drug）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="gamble" <?php echo in_array('gamble',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">赌博（gamble）</span></label>
                                </div>
                            </div>
                        </div>
                    </div>

                    
                    <div id="green_qcloud" class="provider-config" style="<?php echo $conf['green_check']!='2'?'display:none;':''; ?>">
                        <div class="config-section">
                            <h4><i class="fa fa-cloud"></i> 腾讯云配置</h4>
                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">腾讯云SecretId</label>
                                    <input type="text" name="qcloud_green_id" value="<?php echo htmlspecialchars($conf['qcloud_green_id']); ?>" class="form-control"/>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">腾讯云SecretKey</label>
                                    <input type="text" name="qcloud_green_key" value="<?php echo htmlspecialchars($conf['qcloud_green_key']); ?>" class="form-control"/>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">图片检测接入区域</label>
                                    <select class="form-control" name="green_check_region" default="<?php echo $conf['green_check_region']?>">
                                        <option value="ap-beijing">华北地区(北京)</option>
                                        <option value="ap-shanghai">华东地区(上海)</option>
                                        <option value="ap-guangzhou">华南地区(广州)</option>
                                        <option value="ap-mumbai">亚太南部(孟买)</option>
                                        <option value="ap-singapore">亚太东南(新加坡)</option>
                                        <option value="eu-frankfurt">欧洲地区(法兰克福)</option>
                                        <option value="na-ashburn">美国东部(弗吉尼亚)</option>
                                        <option value="na-siliconvalley">美国西部(硅谷)</option>
                                    </select>
                                    <span class="help-text">选择一个离本站服务器最近的区域以提升检测速度</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存设置
                        </button>
                    </div>
                </form>
            </div>
            <div class="card-footer info-footer">
                <i class="fa fa-info-circle"></i>
                <span>
                    阿里云内容安全接口：<a href="https://yundun.console.aliyun.com/?p=cts#/api/statistics" target="_blank" rel="noreferrer">点此进入</a> | 
                    <a href="https://usercenter.console.aliyun.com/#/manage/ak" target="_blank" rel="noreferrer">获取密钥</a> &nbsp;&nbsp;
                    腾讯云内容安全接口：<a href="https://cloud.tencent.com/product/ims" target="_blank" rel="noreferrer">点此进入</a> | 
                    <a href="https://console.cloud.tencent.com/cam/capi" target="_blank" rel="noreferrer">获取密钥</a>
                </span>
            </div>
        </div>

        