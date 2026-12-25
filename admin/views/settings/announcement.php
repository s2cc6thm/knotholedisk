<?php
            
            $action = isset($_GET['action']) ? $_GET['action'] : 'list';
            
            if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['do'])){
                if(!checkRefererHost())exit;
                $do = $_POST['do'];
                
                if($do == 'add' || $do == 'edit'){
                    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
                    $title = trim($_POST['title']);
                    $content = $_POST['content'];
                    $type = intval($_POST['type']);
                    $status = intval($_POST['status']);
                    $sort = intval($_POST['sort']);
                    $start_time = !empty($_POST['start_time']) ? $_POST['start_time'] : null;
                    $end_time = !empty($_POST['end_time']) ? $_POST['end_time'] : null;
                    
                    if(empty($title)){
                        showmsg('公告标题不能为空！', 3);
                    }
                    
                    $data = [
                        ':title' => $title,
                        ':content' => $content,
                        ':type' => $type,
                        ':status' => $status,
                        ':sort' => $sort,
                        ':start_time' => $start_time,
                        ':end_time' => $end_time
                    ];
                    
                    if($do == 'add'){
                        $sql = "INSERT INTO pre_user_announcement (title, content, type, status, sort, start_time, end_time, create_time, update_time) VALUES (:title, :content, :type, :status, :sort, :start_time, :end_time, NOW(), NOW())";
                        $result = $DB->exec($sql, $data);
                        if($result){
                            showmsg('添加公告成功！', 1);
                        }else{
                            showmsg('添加失败：'.$DB->error(), 3);
                        }
                    }else{
                        $data[':id'] = $id;
                        $sql = "UPDATE pre_user_announcement SET title=:title, content=:content, type=:type, status=:status, sort=:sort, start_time=:start_time, end_time=:end_time, update_time=NOW() WHERE id=:id";
                        $result = $DB->exec($sql, $data);
                        if($result !== false){
                            showmsg('修改公告成功！', 1);
                        }else{
                            showmsg('修改失败：'.$DB->error(), 3);
                        }
                    }
                }elseif($do == 'delete'){
                    $id = intval($_POST['id']);
                    $result = $DB->exec("DELETE FROM pre_user_announcement WHERE id=:id", [':id'=>$id]);
                    if($result){
                        exit(json_encode(['code'=>0, 'msg'=>'删除成功']));
                    }else{
                        exit(json_encode(['code'=>-1, 'msg'=>'删除失败']));
                    }
                }elseif($do == 'toggle'){
                    $id = intval($_POST['id']);
                    $status = intval($_POST['status']);
                    $result = $DB->exec("UPDATE pre_user_announcement SET status=:status, update_time=NOW() WHERE id=:id", [':status'=>$status, ':id'=>$id]);
                    if($result !== false){
                        exit(json_encode(['code'=>0, 'msg'=>'操作成功']));
                    }else{
                        exit(json_encode(['code'=>-1, 'msg'=>'操作失败']));
                    }
                }
            }
            
            
            $announcements = $DB->getAll("SELECT * FROM pre_user_announcement ORDER BY sort DESC, id DESC");
            
            
            $edit_item = null;
            if($action == 'edit' && isset($_GET['id'])){
                $edit_id = intval($_GET['id']);
                $edit_item = $DB->getRow("SELECT * FROM pre_user_announcement WHERE id=:id", [':id'=>$edit_id]);
            }
        ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-bullhorn"></i> 公告列表</h3>
                <a href="./set.php?mod=announcement&action=add" class="btn btn-primary btn-sm">
                    <i class="fa fa-plus"></i> 添加公告
                </a>
            </div>
            <div class="card-body">
                <?php if($action == 'list'): ?>
                <div class="announcement-list">
                    <div class="table-responsive-wrapper">
                        <table class="data-table">
                        <thead>
                            <tr>
                                <th width="50">ID</th>
                                <th width="60">排序</th>
                                <th>标题</th>
                                <th width="100">类型</th>
                                <th width="80">状态</th>
                                <th width="160">创建时间</th>
                                <th width="200">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($announcements as $item): ?>
                            <tr>
                                <td data-label="ID"><?php echo $item['id']; ?></td>
                                <td data-label="排序"><?php echo $item['sort']; ?></td>
                                <td data-label="标题"><span class="announcement-title"><?php echo htmlspecialchars($item['title']); ?></span></td>
                                <td data-label="类型">
                                    <?php if($item['type']==1): ?>
                                    <span class="badge badge-info">普通</span>
                                    <?php elseif($item['type']==2): ?>
                                    <span class="badge badge-warning">重要</span>
                                    <?php else: ?>
                                    <span class="badge badge-danger">紧急</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="状态">
                                    <?php if($item['status']==1): ?>
                                    <span class="badge badge-success">启用</span>
                                    <?php else: ?>
                                    <span class="badge badge-default">禁用</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="创建时间"><?php echo $item['create_time']; ?></td>
                                <td class="col-ann-actions" data-label="操作">
                                    <a href="./set.php?mod=announcement&action=edit&id=<?php echo $item['id']; ?>" class="btn btn-xs btn-info"><i class="fa fa-edit"></i> 编辑</a>
                                    <button type="button" class="btn btn-xs <?php echo $item['status']==1?'btn-warning':'btn-success'; ?>" onclick="toggleAnnouncement(<?php echo $item['id']; ?>, <?php echo $item['status']==1?0:1; ?>)"><i class="fa fa-<?php echo $item['status']==1?'pause':'play'; ?>"></i> <?php echo $item['status']==1?'禁用':'启用'; ?></button>
                                    <button type="button" class="btn btn-xs btn-danger" onclick="deleteAnnouncement(<?php echo $item['id']; ?>)"><i class="fa fa-trash"></i> 删除</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($announcements)): ?>
                            <tr class="empty-row">
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-state-icon"><i class="fa fa-bullhorn"></i></div>
                                        <h3>还没有公告</h3>
                                        <p>点击右上角「添加公告」发布第一条通知</p>
                                    </div>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                </div>
                <?php else: ?>
                <form action="./set.php?mod=announcement" method="post" class="settings-form">
                    <input type="hidden" name="do" value="<?php echo $action; ?>"/>
                    <?php if($edit_item): ?>
                    <input type="hidden" name="id" value="<?php echo $edit_item['id']; ?>"/>
                    <?php endif; ?>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告标题 <span class="required">*</span></label>
                            <input type="text" name="title" value="<?php echo $edit_item ? htmlspecialchars($edit_item['title']) : ''; ?>" class="form-control" required placeholder="请输入公告标题"/>
                        </div>
                    </div>
                    
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">公告类型</label>
                            <select class="form-control" name="type">
                                <option value="1" <?php echo ($edit_item && $edit_item['type']==1)?'selected':''; ?>>普通公告</option>
                                <option value="2" <?php echo ($edit_item && $edit_item['type']==2)?'selected':''; ?>>重要公告</option>
                                <option value="3" <?php echo ($edit_item && $edit_item['type']==3)?'selected':''; ?>>紧急公告</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">排序权重</label>
                            <input type="number" name="sort" value="<?php echo $edit_item ? intval($edit_item['sort']) : '0'; ?>" class="form-control" placeholder="数值越大越靠前"/>
                            <span class="help-text">数值越大，公告显示越靠前</span>
                        </div>
                    </div>
                    
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">开始时间</label>
                            <input type="datetime-local" name="start_time" value="<?php echo $edit_item && $edit_item['start_time'] ? date('Y-m-d\TH:i', strtotime($edit_item['start_time'])) : ''; ?>" class="form-control"/>
                            <span class="help-text">留空表示立即显示</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">结束时间</label>
                            <input type="datetime-local" name="end_time" value="<?php echo $edit_item && $edit_item['end_time'] ? date('Y-m-d\TH:i', strtotime($edit_item['end_time'])) : ''; ?>" class="form-control"/>
                            <span class="help-text">留空表示永不过期</span>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告内容（支持HTML）</label>
                            <textarea class="form-control" name="content" rows="8" placeholder="支持HTML代码"><?php echo $edit_item ? htmlspecialchars($edit_item['content']) : ''; ?></textarea>
                            <span class="help-text">支持HTML标签，可用于添加链接、样式等</span>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">状态</label>
                            <select class="form-control" name="status">
                                <option value="1" <?php echo (!$edit_item || $edit_item['status']==1)?'selected':''; ?>>启用</option>
                                <option value="0" <?php echo ($edit_item && $edit_item['status']==0)?'selected':''; ?>>禁用</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> <?php echo $action=='add'?'添加公告':'保存修改'; ?>
                        </button>
                        <a href="./set.php?mod=announcement" class="btn btn-default">
                            <i class="fa fa-arrow-left"></i> 返回列表
                        </a>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
        
        
        
        <script src="<?php echo asset_url('js/admin-set-announcement.js', '../assets/'); ?>"></script>

        