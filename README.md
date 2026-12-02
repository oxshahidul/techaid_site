# TechAid Technology Website

TechAid Technology IT Services-এর responsive multi-page website। Nginx static pages serve করে; contact form ও content editor-এর জন্য PHP-FPM এবং MySQL প্রয়োজন।

## Nginx Deployment

1. Nginx, PHP-FPM, PHP CLI, এবং Composer install করুন। এই repository-র `nginx.conf` আপনার domain ও document root অনুযায়ী edit করে Nginx site config হিসেবে install করুন। Config-এ PHP-FPM socket `/run/php/php8.3-fpm.sock`; আপনার PHP version অনুযায়ী path বদলাতে হতে পারে।
2. Website files `/var/www/tech-sheba`-তে deploy করে ওই directory-তে চালান:

	```sh
	composer install --no-dev --optimize-autoloader
	```

3. MySQL database তৈরি করুন এবং schema import করুন:

	```sh
	mysql -u root -p < database/schema.sql
	```

	PHP-তে `pdo_mysql` extension enable করুন। MySQL prompt-এ আলাদা সীমিত-privilege user তৈরি করুন:

	```sql
	CREATE USER 'techsheba_cms'@'127.0.0.1' IDENTIFIED BY 'replace-with-database-password';
	GRANT SELECT, INSERT, UPDATE ON tech_sheba.cms_content TO 'techsheba_cms'@'127.0.0.1';
	```
4. PHP-FPM pool config-এ CMS, admin login ও SMTP environment variables সেট করুন; উদাহরণ, `/etc/php/8.3/fpm/pool.d/www.conf`-এর `[www]` section:

	```ini
	env[CMS_DB_HOST] = 127.0.0.1
	env[CMS_DB_NAME] = tech_sheba
	env[CMS_DB_USER] = techsheba_cms
	env[CMS_DB_PASSWORD] = replace-with-database-password
	env[CMS_ADMIN_USERNAME] = Tech
	env[CMS_ADMIN_PASSWORD_HASH] = replace-with-password-hash
	env[TECH_SHEBA_SMTP_USER] = your-smtp-account@example.com
	env[TECH_SHEBA_SMTP_PASSWORD] = your-new-app-password
	env[TECH_SHEBA_CONTACT_EMAIL] = contact24.techaid@gmail.com
	```

	নতুন admin password-এর hash terminal-এ hidden input দিয়ে তৈরি করুন; password command history-তে থাকবে না:

	```sh
	read -rsp 'New admin password: ' CMS_ADMIN_PASSWORD
	printf '\n'
	CMS_ADMIN_PASSWORD="$CMS_ADMIN_PASSWORD" php -r 'echo password_hash(getenv("CMS_ADMIN_PASSWORD"), PASSWORD_DEFAULT), PHP_EOL;'
	unset CMS_ADMIN_PASSWORD
	```

	Output-টি `CMS_ADMIN_PASSWORD_HASH`-এ দিন। PHP version/path অনুযায়ী pool config-এর location ভিন্ন হতে পারে। Secrets source code বা public web directory-তে রাখবেন না।
5. PHP-FPM ও Nginx reload করুন এবং Nginx config যাচাই করুন:

	```sh
	sudo nginx -t
	sudo systemctl reload php8.3-fpm nginx
	```

`/admin` থেকে page text, image paths, এবং blog article details edit করুন। Content overrides MySQL-এ থাকে; default content source HTML/JSON files-এ অক্ষত থাকে। Nginx `/admin` ও content API-কে PHP-FPM-এ পাঠায়।

Image upload JPEG, PNG, GIF, ও WebP সমর্থন করে (সর্বোচ্চ 8 MB)। PHP-FPM user-এর `images/` directory-তে write permission লাগবে; PHP configuration-এ `upload_max_filesize = 8M` এবং `post_max_size = 10M` নিশ্চিত করুন। Uploaded files `images/uploads/`-এ random filename-এ রাখা হয়।

Nginx `nginx.conf`-এর security headers, directory listing বন্ধ করা, ও sensitive file block করার নিয়ম প্রয়োগ করে। `.htaccess` Apache-এর জন্য; Nginx এটি পড়ে না.

আগের SMTP app password source code থেকে সরানো হয়েছে; mail provider-এ সেটি revoke করে নতুন app password ব্যবহার করুন।

