#!/bin/bash

# Script pour corriger les permissions Laravel
# Usage: sudo ./fix-permissions.sh

echo "🔧 Fixing Laravel storage and cache permissions..."

# Set proper ownership
chown -R ubuntu:www-data storage bootstrap/cache

# Set directory permissions
find storage bootstrap/cache -type d -exec chmod 775 {} \;

# Set file permissions
find storage bootstrap/cache -type f -exec chmod 664 {} \;

# Ensure livewire-tmp is accessible
chmod 775 storage/app/private/livewire-tmp

echo "✅ Permissions fixed successfully!"
echo ""
echo "Current permissions:"
ls -ld storage/app/private/livewire-tmp
