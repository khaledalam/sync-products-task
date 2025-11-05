# Sync Products Task


## Screenshots

### 1. Command Output
Product sync artisan command showing progress bar and summary:

![Command Output](screenshots/command_output.png)

---

### 2. Database Tables
- **Diagram**
  ![DB Diagram](screenshots/db_diagram.png)
- **Categories**
  ![DB Categories](screenshots/db_category.png)

- **Products**
  ![DB Products](screenshots/db_products.png)

- **Category ↔ Product Pivot**
  ![DB Category Product](screenshots/db_category_product.png)

- **Sync Logs**
  ![DB Sync Logs](screenshots/db_sync_logs.png)

- **Product Job Logs**
  ![DB Product Job Logs](screenshots/db_product_job_logs.png)

- **Job Batches**
  ![DB Job Batches](screenshots/db_job_batches.png)

- **Products Files**<br />
  ![Products Files](screenshots/products_files.png)
  #### We can change the distribution, file structure, and patterns based on project needs. Additionally, we can use a cloud storage driver (such as Amazon S3, DigitalOcean Spaces, or others) for storing product images and files, depending on the requirements.

---

### 3. Horizon Dashboard
Queued jobs monitored in Laravel Horizon:

![UI Horizon](screenshots/ui_horizon.png)

---

### 4. Running Services (Docker)
Docker Compose services for app, DB, Redis, Adminer, Horizon, etc.:

![Services](screenshots/services.png)


### Install:

Create .env file and configure it:

```bash
cp .env.example .env

# -----------------

APP_PORT=8000
ADMINER_PORT=8080

PRODUCTSYNC_ENABLED=true
PRODUCTSYNC_URL=https://fakestoreapi.com/products
PRODUCTSYNC_ADMIN_EMAIL=khaledalam.net@gmail.com
PRODUCTSYNC_CHUNK=10
PRODUCTSYNC_QUEUE_PRODUCTS=product-sync
PRODUCTSYNC_QUEUE_IMAGES=media-downloads
PRODUCTSYNC_QUEUE_MAIL=notifications
PRODUCTSYNC_RATE_LIMIT_ATTEMPTS_PER_MINUTE=-1
PRODUCTSYNC_ENABLE_SCHEDULE=true
```

```bash
docker-compose up --build -d 
```

```
docker compose exec sync_products_task_app sh

composer install

php artisan key:generate

php artisan migrate
 
php artisan products:sync --wait
```




### Laravel app:
http://localhost:8000/

### Horizon UI:
http://localhost:8000/horizon/dashboard

### DB adminer:
http://localhost:8080/

```
Server: sync_products_task_db
Username: laraveluser
Password: laraveluserpass
Database: laravel
```



### Schedule command (bootstrap/app.php):

```
% docker compose exec sync_products_task_app sh
/var/www/html # php artisan schedule:list

* * * * *  php artisan products:sync ............. Next Due: 48 seconds from now
```


###  Horizon:supervisors
```shell
/var/www/html # php artisan horizon:supervisors

+--------------------------------+-----+---------+-----------------------------------------------------------------------------------------------+-----------+
| Name                           | PID | Status  | Workers                                                                                       | Balancing |
+--------------------------------+-----+---------+-----------------------------------------------------------------------------------------------+-----------+
| 3508a96c54c6-FVtv:supervisor-1 | 16  | running | redis:default (1), redis:product-sync (1), redis:media-downloads (1), redis:notifications (1) | auto      |
+--------------------------------+-----+---------+-----------------------------------------------------------------------------------------------+-----------+
```

### Supervisor:

```
/var/www/html # supervisorctl status
cron-job                         RUNNING   pid 9, uptime 0:03:58
horizon                          RUNNING   pid 10, uptime 0:03:58
php-fpm                          RUNNING   pid 11, uptime 0:03:58
```

### Notification:
_feel free to switch to smtp._

MAIL_MAILER=log

#### To check:
```bash
tail -f storage/logs/laravel.log
```

```shell
[2025-08-19 01:52:10] local.DEBUG: From: Laravel <khaledalam.net@gmail.com>
To: khaledalam.net@gmail.com
Subject: Product sync succeeded
MIME-Version: 1.0
Date: Tue, 19 Aug 2025 01:52:10 +0000
Message-ID: <767e4de94bfb6c806b24d38ad4b9577f@gmail.com>
Content-Type: multipart/alternative; boundary=cNdh9bN-

--cNdh9bN-
Content-Type: text/plain; charset=utf-8
Content-Transfer-Encoding: quoted-printable
```


### Testing
```sh
/var/www/html # php artisan test

   PASS  Tests\Feature\ProductSyncTest
  ✓ command dispatches batch and updates log                                                                                0.34s  
  ✓ idempotent upsert                                                                                                       0.16s  
  ✓ skips products with missing fields                                                                                      0.03s  
  ✓ deduplicates duplicate external ids in payload                                                                          0.03s  
  ✓ configurable api url via option overrides config                                                                        0.04s  
  ✓ downloads image and creates category pivot                                                                              0.03s  
  ✓ allows zero price and rejects negative                                                                                  0.04s  
  ✓ api failure returns failure and no log created                                                                          0.32s  
  ✓ image download failure is non fatal                                                                                     0.26s  
  ✓ category pivot is idempotent                                                                                            0.06s  
  ✓ existing product with same external id is updated not duplicated                                                        0.04s  

  Tests:    11 passed (43 assertions)
  Duration: 1.45s

/var/www/html # 

```
