<?php

include "../includes/authentication.php";
include "../includes/tab_content.php";
?>
<?php $pages = 'departments'; ?>
<?php include '../includes/header.php'; ?>
<?php // include '../includes/connection.php';

?>
<?php
$departments_per = _get_user_perby_role($_SESSION['user_id'],'departments',$con);

if($_SESSION['role']!='admin' && $_SESSION['role']!='employee'){ 
    // echo "not admin ------>" . $_SESSION['role'];
    echo "<script>
            window.location.href='../index.php';
            </script>";
}elseif($_SESSION['role']=='employee' && $departments_per!=1){ 
    // echo "not admin ------>" . $_SESSION['role'];
    echo "<script>
            window.location.href='../index.php';
            </script>";
}
if (isset($_GET['id']) && isset($_GET['unique_code'])) {
    if (empty($_GET['id'])) {
        echo "<script>
            window.location.href='" . ADMIN_URL . "departments/index.php';
            </script>";
    }
}
?>
<?php
if (isset($_POST['submit'])) {
        $department_id = (int) trim($_POST['department_id'], "'");
        $title = mysqli_real_escape_string($con, $_POST['title']);
        $name = mysqli_real_escape_string($con, $_POST['name']);
        $description = mysqli_real_escape_string($con, $_POST['description']);
        $content = mysqli_real_escape_string($con, $_POST['content']);
        $keywords = mysqli_real_escape_string($con, $_POST['keywords']);
        $h1 = mysqli_real_escape_string($con, $_POST['h1']);
 
        $q = "UPDATE `departments` SET title='$title',name='$name', description='$description',content='$content',keywords='$keywords',h1='$h1' where id='$department_id'";
        // var_dump($q);
        $sql = mysqli_query($con, $q);
        $content_saved = $sql && save_entity_content($con, 'department', $department_id, $_POST);
        
        if ($content_saved) {
            $_SESSION['success'] = 'Data Updated successfully.';
        } else {
            $_SESSION['error'] = 'Something went wrong.';
        }
}
?>
<?php
if (!empty($_SESSION['success'])) {
    echo '<div class="alert alert-success alert-dismissible fade show mb-4 show msg_box" role="alert">
            <strong>' . $_SESSION['success'] . '</strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>';
    $_SESSION['success'] = "";
    echo "
             <script>
                     setTimeout(function(){
                         window.location.href='" . ADMIN_URL . "/departments/index.php';
                         document.querySelector('.msg_box').remove();
                     }, 3000);
                 
             </script>";
}
if (!empty($_SESSION['error'])) {
    echo '<div class="alert alert-danger alert-dismissible fade show mb-4 msg_box" role="alert">
            <strong> ' . $_SESSION['error'] . ' </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>';
    $_SESSION['error'] = "";
    echo "
             <script>
                     setTimeout(function(){
                         //window.location.reload();
                         document.querySelector('.msg_box').remove();
                     }, 3000);
                 
             </script>";
}

?>

<div class="row">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
            <h4 class="mb-sm-0">Edit</h4>
        </div>
    </div>
</div>
<div class="row">
    <div class="col-lg-12">
        <div class="card">
            <!-- <div class="card-header">
                <h4 class="card-title mb-0">Change Password</h4>
            </div> -->
            <?php
            // The list links here with a quoted id: edit.php?id='1'
            $edit_department_id = (int) trim($_GET['id'] ?? '', "'");
            $fetch_departments = mysqli_fetch_assoc(mysqli_query($con, "SELECT * FROM `departments` where id=$edit_department_id"));
            $entity = 'department';
            $entity_tabs = $fetch_departments ?: array();
            $entity_faqs = get_entity_faqs($con, 'department', $edit_department_id);
            ?>
            <form action="" method="post" id="dept_form" enctype="multipart/form-data">
                <input type="hidden" name="department_id" value="<?php echo $edit_department_id; ?>">
                <div class="card-body">
                    <div class="row gy-4">

                        <div class="col-xxl-12 col-md-12">
                            <div class="col-md-6">
                                <label for="name" class="form-label">Name : <span class="text-danger">*</span></label>
                                <input type="text" name="name" placeholder="Enter Name " class="form-control" id="name" value="<?php echo $fetch_departments['name']; ?>">
                            </div>
                        </div>
                        <div class="col-xxl-12 col-md-12">
                            <div class="col-md-6">
                                <label for="title" class="form-label">Title : <span class="text-danger">*</span></label>
                                <input type="text" name="title" placeholder="Enter Title" class="form-control" id="title" value="<?php echo $fetch_departments['title']; ?>">
                            </div>
                        </div>
                        <div class="col-xxl-12 col-md-12">
                            <div class="col-md-6">
                                <label for="description" class="form-label">Meta Description : <span class="text-danger">*</span></label>
                                <textarea rows="5" name="description" class="form-control" id="description"><?php echo $fetch_departments['description']; ?></textarea>
                            </div>
                        </div>
                        <div class="col-xxl-12 col-md-12">
                            <div class="col-md-6">
                                <label for="keywords" class="form-label">Meta Keywords : <span class="text-danger">*</span></label>
                                <textarea rows="3" name="keywords" class="form-control" id="keywords"><?php echo $fetch_departments['keywords']; ?></textarea>
                            </div>
                        </div>
                        <div class="col-xxl-12 col-md-12">
                            <div class="col-md-6">
                                <label for="h1" class="form-label">H1 : <span class="text-danger">*</span></label>
                                <textarea rows="3" name="h1" class="form-control" id="h1"><?php echo $fetch_departments['h1']; ?></textarea>
                            </div>
                        </div>
                        <div class="col-xxl-12 col-md-12">
                            <div class="col-md-6">
                                <label for="content" class="form-label">Content : <span class="text-danger">*</span></label>
                                <textarea rows="5" name="content" class="form-control d-none" id="content"><?php echo $fetch_departments['content']; ?></textarea>
                                <div class="ckeditor-classic-total ckeditor-classic-job-profile"><?php echo $fetch_departments['content']; ?></div>
                            </div>
                        </div>

                        <?php include '../includes/tab_content_fields.php'; ?>

                        <div class="col-lg-12">
                            <div class="text-start">
                                <button type="submit" class="btn btn-primary" name="submit">Submit</button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<?php include "../includes/footer.php" ?>
<script>
    $(document).ready(function() {
        $('#dept_form').validate({
            rules: {
                'name': "required",
                'title': "required",
                'description': "required",
                //'keywords': "required",
                'h1': "required",
                'content': "required",
            },
            
        });

        ClassicEditor.create(document.querySelector(".ckeditor-classic-job-profile"))
        .then(function(c) {
            c.ui.view.editable.element.style.height = "200px";
        })
        .catch(function(c) {
            console.error(c);
        });

        $('#dept_form').submit(function(event) {
            $('.ckeditor-classic-total').each(function(i, obj) {
                var data = $(this).parent().find(".ck-editor .ck-editor__main .ck-editor__editable").html();
                if (data != "")
                    $(this).parent().find('textarea').val(data);
            });
        });
    });
    
</script>