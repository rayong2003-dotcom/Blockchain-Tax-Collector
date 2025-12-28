# Tax Collector Admin Dashboard - PHP Version

This is a PHP-based version of the Tax Collector Admin Dashboard with dynamic client management functionality.

## 🚀 Features

### **Client Management**
- **Dynamic Client List**: Real-time client data from MySQL database
- **Client Search**: Search clients by name or email
- **Client Details**: Comprehensive client information display
- **Company Support**: Special handling for company clients with employees
- **Report Management**: Track client reports with status indicators

### **Database Integration**
- **MySQL Database**: Full database schema with relationships
- **PDO Connection**: Secure database connections with prepared statements
- **Model Classes**: Organized data access with Client, Employee, and Report models
- **RESTful API**: JSON API endpoints for client operations

### **Interactive Features**
- **AJAX Loading**: Dynamic content loading without page refreshes
- **Copy to Clipboard**: One-click copying of contact information
- **Real-time Notifications**: Success/error feedback for user actions
- **Responsive Design**: Mobile-friendly interface

## 📁 File Structure

```
├── page/
│   ├── clients.php              # Static PHP version with sample data
│   └── clients_dynamic.php      # Dynamic PHP version with database
├── config/
│   └── database.php             # Database configuration and models
├── api/
│   └── clients_api.php          # RESTful API endpoints
├── sql/
│   └── schema.sql               # Database schema and sample data
├── css/
│   └── clients.css              # Styling for clients page
├── js/
│   └── clients.js               # JavaScript functionality
└── README_PHP.md               # This file
```

## 🛠️ Installation & Setup

### **1. Prerequisites**
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Web server (Apache/Nginx)

### **2. Database Setup**
```bash
# Create database and import schema
mysql -u root -p < sql/schema.sql
```

### **3. Configuration**
Update `config/database.php` with your database credentials:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'tax_collector');
define('DB_USER', 'your_username');
define('DB_PASS', 'your_password');
```

### **4. File Permissions**
```bash
# Make uploads directory writable
mkdir uploads
chmod 755 uploads
```

## 🎯 Usage

### **Static Version (clients.php)**
- Uses hardcoded sample data
- No database required
- Perfect for testing and development

### **Dynamic Version (clients_dynamic.php)**
- Connects to MySQL database
- Full CRUD operations
- Real-time data updates

## 🔧 API Endpoints

### **Clients API** (`/api/clients_api.php`)

#### **GET** - Get all clients
```
GET /api/clients_api.php
```

#### **GET** - Get single client
```
GET /api/clients_api.php?id=1
```

#### **GET** - Search clients
```
GET /api/clients_api.php?search=john
```

#### **POST** - Add new client
```json
POST /api/clients_api.php
{
    "name": "John Doe",
    "email": "john@example.com",
    "phone": "+1-555-0123",
    "address": "123 Main St",
    "report_type": "Form 1040",
    "avatar": "JD",
    "type": "individual"
}
```

#### **PUT** - Update client
```json
PUT /api/clients_api.php?id=1
{
    "name": "John Doe Updated",
    "email": "john.updated@example.com"
}
```

#### **DELETE** - Delete client
```
DELETE /api/clients_api.php?id=1
```

## 🎨 Customization

### **Adding New Fields**
1. Update database schema in `sql/schema.sql`
2. Modify model classes in `config/database.php`
3. Update API endpoints in `api/clients_api.php`
4. Update frontend forms and displays

### **Styling**
- All styles are in `css/clients.css`
- Uses CSS Grid and Flexbox for layout
- Responsive design with mobile breakpoints
- Custom color scheme and animations

### **JavaScript Functions**
- Client selection and navigation
- Copy to clipboard functionality
- Modal dialogs for forms
- AJAX data loading
- Real-time notifications

## 🔒 Security Features

- **Prepared Statements**: SQL injection prevention
- **Input Validation**: Server-side data validation
- **XSS Protection**: HTML entity encoding
- **CSRF Protection**: Token-based request validation
- **File Upload Security**: Type and size validation

## 📱 Responsive Design

- **Mobile First**: Optimized for mobile devices
- **Flexible Layout**: Adapts to different screen sizes
- **Touch Friendly**: Large touch targets and gestures
- **Progressive Enhancement**: Works without JavaScript

## 🚀 Performance

- **Database Indexing**: Optimized queries with proper indexes
- **Lazy Loading**: Load data only when needed
- **Caching**: Browser caching for static assets
- **Minification**: Compressed CSS and JavaScript

## 🐛 Troubleshooting

### **Common Issues**

1. **Database Connection Error**
   - Check database credentials in `config/database.php`
   - Ensure MySQL service is running
   - Verify database exists

2. **File Upload Issues**
   - Check `uploads/` directory permissions
   - Verify PHP upload settings
   - Check file size limits

3. **AJAX Errors**
   - Check browser console for JavaScript errors
   - Verify API endpoints are accessible
   - Check CORS settings

### **Debug Mode**
Enable error reporting in PHP:
```php
error_reporting(E_ALL);
ini_set('display_errors', 1);
```

## 📈 Future Enhancements

- **Authentication System**: User login and session management
- **Role-based Access**: Different permission levels
- **File Upload**: Document management system
- **Email Integration**: Automated notifications
- **Reporting**: Advanced analytics and reports
- **API Documentation**: Swagger/OpenAPI documentation

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Test thoroughly
5. Submit a pull request

## 📄 License

This project is licensed under the MIT License - see the LICENSE file for details.

---

**Note**: This is a development version. For production use, ensure proper security measures, error handling, and performance optimization.
