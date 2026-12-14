<div class="content py-3">
    <div class="card rounded-0 shadow">
        <div class="card-body">
            <h3>Welcome to Bakery Shop Management System</h3>
            <hr>
            <div class="col-12">
                <div class="row gx-3 row-cols-4">
                    <div class="col">
                        <div class="card text-dark">
                            <div class="card-body">
                                <div class="w-100 d-flex align-items-center">
                                    <div class="col-auto pe-1">
                                        <span class="fa fa-th-list fs-3 text-primary"></span>
                                    </div>
                                    <div class="col-auto flex-grow-1">
                                        <div class="fs-5"><b>Catrgories</b></div>
                                        <div class="fs-6 text-end fw-bold">
                                            <?php 
                                            $cat_res = ($conn && $conn instanceof D1Connection) ? @$conn->query("SELECT count(category_id) as `count` FROM `category_list` where delete_flag = 0 ") : false;
                                            $category = ($cat_res && $cat_res instanceof D1Result) ? ($cat_res->fetch_array()['count'] ?? 0) : 0;
                                            echo $category > 0 ? format_num($category) : 0 ;
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="card text-dark">
                            <div class="card-body">
                                <div class="w-100 d-flex align-items-center">
                                    <div class="col-auto pe-1">
                                        <span class="fas fa-shopping-bag fs-3 text-secondary"></span>
                                    </div>
                                    <div class="col-auto flex-grow-1">
                                        <div class="fs-5"><b>Products</b></div>
                                        <div class="fs-6 text-end fw-bold">
                                            <?php 
                                            $prod_res = ($conn && $conn instanceof D1Connection) ? @$conn->query("SELECT count(product_id) as `count` FROM `product_list` where delete_flag = 0 ") : false;
                                            $product = ($prod_res && $prod_res instanceof D1Result) ? ($prod_res->fetch_array()['count'] ?? 0) : 0;
                                            echo $product > 0 ? format_num($product) : 0 ;
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="card text-dark">
                            <div class="card-body">
                                <div class="w-100 d-flex align-items-center">
                                    <div class="col-auto pe-1">
                                        <span class="fa fa-file-alt fs-3 text-info"></span>
                                    </div>
                                    <div class="col-auto flex-grow-1">
                                        <div class="fs-5"><b>Total Stocks</b></div>
                                        <div class="fs-6 text-end fw-bold">
                                            <?php 
                                            $stock = 0;
                                            $stock_in_map = [];
                                            $stock_out_map = [];
                                            if ($conn && $conn instanceof D1Connection) {
                                                $in_map_q = @$conn->query("SELECT product_id, sum(quantity) as `total` FROM `stock_list` where strftime('%s', date(`expiry_date`) || ' 23:59:59') >= strftime('%s', 'now') group by product_id");
                                                if ($in_map_q && $in_map_q instanceof D1Result) {
                                                    while ($mr = $in_map_q->fetch_assoc()) {
                                                        $stock_in_map[$mr['product_id']] = floatval($mr['total'] ?? 0);
                                                    }
                                                }
                                                $out_map_q = @$conn->query("SELECT product_id, sum(quantity) as `total` FROM `transaction_items` group by product_id");
                                                if ($out_map_q && $out_map_q instanceof D1Result) {
                                                    while ($mr = $out_map_q->fetch_assoc()) {
                                                        $stock_out_map[$mr['product_id']] = floatval($mr['total'] ?? 0);
                                                    }
                                                }
                                            }
                                            $stock_query = ($conn && $conn instanceof D1Connection) ? @$conn->query("SELECT * FROM `stock_list` where product_id in (SELECT product_id FROM `product_list` where delete_flag = 0) and strftime('%s', `expiry_date`) >= strftime('%s', 'now') ") : false;
                                            if($stock_query && $stock_query instanceof D1Result):
                                                while($row = $stock_query->fetch_assoc()):
                                                    $stock_in = $stock_in_map[$row['product_id']] ?? 0;
                                                    $stock_out = $stock_out_map[$row['product_id']] ?? 0;
                                                    $stock_in = $stock_in > 0 ? $stock_in : 0;
                                                    $stock_out = $stock_out > 0 ? $stock_out : 0;
                                                    $qty = $stock_in-$stock_out;
                                                    $qty = $qty > 0 ? $qty : 0;
                                                    $stock += $qty;
                                                endwhile;
                                            endif;
                                            echo $stock > 0 ? format_num($stock) : 0 ;
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="card text-dark">
                            <div class="card-body">
                                <div class="w-100 d-flex align-items-center">
                                    <div class="col-auto pe-1">
                                        <span class="fa fa-coins fs-3 text-warning"></span>
                                    </div>
                                    <div class="col-auto flex-grow-1">
                                        <div class="fs-5"><b>Today's Sales</b></div>
                                        <div class="fs-6 text-end fw-bold">
                                            <?php 
                                            $sales_q = ($conn && $conn instanceof D1Connection) ? @$conn->query("SELECT sum(total) as `total` FROM `transaction_list` where date(date_added) = date('now') ".(($_SESSION['type'] != 1)? " and user_id = '{$_SESSION['user_id']}' " : "")) : false;
                                            $sales = ($sales_q && $sales_q instanceof D1Result) ? ($sales_q->fetch_array()[0] ?? 0) : 0;
                                            echo $sales > 0 ? format_num($sales) : 0 ;
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-12">
                        <h3>Stock Available</h3>
                        <hr>
                        <table class="table table-striped table-hover table-bordered" id="inventory">
                            <colgroup>
                                <col width="25%">
                                <col width="25%">
                                <col width="25%">
                                <col width="25%">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="py-0 px-1">Category</th>
                                    <th class="py-0 px-1">Product Code</th>
                                    <th class="py-0 px-1">Product Name</th>
                                    <th class="py-0 px-1">Available Quantity</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                    $sql = "SELECT p.*,c.name as cname FROM `product_list` p inner join `category_list` c on p.category_id = c.category_id where p.status = 1 and p.delete_flag = 0 order by p.`name` asc";
                                    $qry = ($conn && $conn instanceof D1Connection) ? @$conn->query($sql) : false;
                                    if ($qry && $qry instanceof D1Result):
                                        while($row = $qry->fetch_assoc()):
                                            $stock_in = $stock_in_map[$row['product_id']] ?? 0;
                                            $stock_out = $stock_out_map[$row['product_id']] ?? 0;
                                            $stock_in = $stock_in > 0 ? $stock_in : 0;
                                            $stock_out = $stock_out > 0 ? $stock_out : 0;
                                            $qty = $stock_in-$stock_out;
                                            $qty = $qty > 0 ? $qty : 0;
                                ?>
                                    <tr class="<?php echo $qty < 50? "bg-danger bg-opacity-25":'' ?>">
                                        <td class="td py-0 px-1"><?php echo htmlspecialchars($row['cname'] ?? '') ?></td>
                                        <td class="td py-0 px-1"><?php echo htmlspecialchars($row['product_code'] ?? '') ?></td>
                                        <td class="td py-0 px-1"><?php echo htmlspecialchars($row['name'] ?? '') ?></td>
                                        <td class="td py-0 px-1 text-end">
                                            <?php  if($_SESSION['type'] == 1): ?>
                                            <?php echo $qty < ($row['alert_restock'] ?? 0)? "<a href='javascript:void(0)' class='restock me-1' data-pid = '".$row['product_id']."' data-name = '".htmlspecialchars($row['product_code'].' - '.$row['name'])."'> Restock</a>":'' ?>
                                            <?php endif; ?>
                                            <?php echo $qty ?></td>
                                    </tr>
                                <?php 
                                        endwhile; 
                                    endif;
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    $(function(){
        $('.restock').click(function(){
            uni_modal('Add New Stock for <span class="text-primary">'+$(this).attr('data-name')+"</span>","manage_stock.php?pid="+$(this).attr('data-pid'))
        })
        $('table#inventory').dataTable()
    })
</script>
