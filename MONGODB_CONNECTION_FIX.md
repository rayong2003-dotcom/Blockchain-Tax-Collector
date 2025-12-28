# MongoDB Atlas Connection Fix Guide

## Problem
You're experiencing a connection timeout error:
```
Unable to connect: connect ETIMEDOUT 159.143.94.107:27017
```

This typically means your IP address is not whitelisted in MongoDB Atlas Network Access List.

## Solution Steps

### 1. Add Your IP Address to MongoDB Atlas Network Access List

1. **Log in to MongoDB Atlas**
   - Go to https://cloud.mongodb.com/
   - Sign in with your account

2. **Navigate to Network Access**
   - Click on your project/cluster
   - In the left sidebar, click **"Network Access"** (under Security)

3. **Add Your IP Address**
   - Click **"Add IP Address"** button
   - You have two options:
     - **Option A**: Click **"Add Current IP Address"** (recommended) - This automatically adds your current IP
     - **Option B**: Manually enter your IP address
   - Click **"Confirm"**

4. **Allow All IPs (Development Only - NOT Recommended for Production)**
   - If you need to allow all IPs temporarily (for testing only):
     - Click **"Add IP Address"**
     - Enter `0.0.0.0/0` (allows all IPs)
     - ⚠️ **WARNING**: This is insecure and should only be used for development/testing

### 2. Verify Database User Credentials

1. **Check Database Access**
   - In MongoDB Atlas, go to **"Database Access"** (under Security)
   - Verify the user `tax` exists and has proper permissions
   - If needed, reset the password

### 3. Check Your Network/Firewall

- Ensure your firewall is not blocking port 27017
- Check if you're behind a corporate firewall/proxy
- Try connecting from a different network to test

### 4. Test the Connection

After adding your IP address, wait 1-2 minutes for the changes to propagate, then test your connection again.

## Quick Test Script

You can test your MongoDB connection by creating a test file:

```php
<?php
require __DIR__ . '/vendor/autoload.php';

try {
    $uri = "mongodb+srv://tax:tax123@cluster0.p01usfc.mongodb.net/tax_collector?retryWrites=true&w=majority&authSource=admin";
    $client = new MongoDB\Client($uri);
    
    // Test connection
    $databases = $client->listDatabases();
    echo "✅ Connection successful!\n";
    echo "Available databases:\n";
    foreach ($databases as $database) {
        echo "  - " . $database->getName() . "\n";
    }
} catch (Exception $e) {
    echo "❌ Connection failed: " . $e->getMessage() . "\n";
    echo "\nPlease check:\n";
    echo "1. Your IP is whitelisted in MongoDB Atlas Network Access\n";
    echo "2. Database credentials are correct\n";
    echo "3. Your internet connection is working\n";
}
?>
```

## Common Issues

### Issue: IP Address Changes Frequently
**Solution**: If your IP changes frequently (e.g., home internet), consider:
- Using `0.0.0.0/0` for development (NOT for production)
- Setting up a VPN with a static IP
- Using MongoDB Atlas VPC Peering for production

### Issue: Still Getting Timeout After Adding IP
**Solutions**:
1. Wait 2-3 minutes for changes to propagate
2. Clear your browser cache and try again
3. Check if you're behind a proxy/VPN that changes your IP
4. Verify the connection string is correct
5. Check MongoDB Atlas cluster status (might be paused)

### Issue: Connection Works Sometimes But Not Always
**Possible Causes**:
- IP address changes (dynamic IP)
- Network instability
- MongoDB Atlas cluster might be paused (free tier pauses after inactivity)

## Security Best Practices

1. **Never commit credentials to version control**
   - Use environment variables for connection strings
   - Consider using `.env` files (not committed to git)

2. **Use specific IP addresses in production**
   - Avoid `0.0.0.0/0` in production
   - Only whitelist known IP addresses

3. **Use strong passwords**
   - Ensure your MongoDB user has a strong password
   - Rotate passwords regularly

## Need More Help?

- MongoDB Atlas Documentation: https://docs.atlas.mongodb.com/
- MongoDB Connection String Guide: https://docs.mongodb.com/manual/reference/connection-string/
- MongoDB Atlas Support: Available in your Atlas dashboard






