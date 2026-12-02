<?php
/**
 * CartItem — Quản lý giỏ hàng 2 chiều: bộ nhớ đệm $_SESSION['cart'] và lưu trữ bền vững bảng cart_items.
 */
class CartItem extends BaseModel
{
    protected string $table = 'cart_items';

    public function getCartToken(): string
    {
        if (!empty($_SESSION['cart_token'])) {
            return (string)$_SESSION['cart_token'];
        }
        if (!empty($_COOKIE['vaa_cart_token'])) {
            $_SESSION['cart_token'] = (string)$_COOKIE['vaa_cart_token'];
            return $_SESSION['cart_token'];
        }
        $token = bin2hex(random_bytes(16));
        $_SESSION['cart_token'] = $token;
        if (!headers_sent()) {
            setcookie('vaa_cart_token', $token, time() + 86400 * 30, '/');
        }
        return $token;
    }

    private function getCustomerId(): ?int
    {
        return !empty($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : null;
    }

    /**
     * Lấy giỏ hàng từ Session; nếu Session trống thì tự động nạp lại từ bảng cart_items.
     */
    public function getSessionItems(): array
    {
        if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
            return $_SESSION['cart'];
        }

        $_SESSION['cart'] = [];
        try {
            $token = $this->getCartToken();
            $customerId = $this->getCustomerId();
            $rows = $this->db->fetchAll(
                "SELECT * FROM cart_items
                 WHERE cart_token = ? OR (? IS NOT NULL AND customer_id = ?)
                 ORDER BY id ASC",
                [$token, $customerId, $customerId]
            );

            foreach ($rows as $row) {
                $cartKey = (string)$row['cart_key'];
                $toppings = json_decode((string)($row['toppings'] ?? '[]'), true);
                if (!is_array($toppings)) {
                    $toppings = [];
                }
                $price = (float)$row['total_price'];
                $_SESSION['cart'][$cartKey] = [
                    'cart_id'      => $cartKey,
                    'item_key'     => $cartKey,
                    'product_id'   => (int)$row['product_id'],
                    'product_name' => $row['name'],
                    'name'         => $row['name'],
                    'image'        => $row['image'],
                    'size'         => $row['size'] ?: 'Tiêu chuẩn',
                    'size_name'    => $row['size'] ?: 'Tiêu chuẩn',
                    'temperature'  => $row['temperature'] ?: 'cold',
                    'sugar'        => $row['sugar'] ?? '',
                    'sugar_name'   => $row['sugar'] ?: 'Tiêu chuẩn',
                    'ice'          => $row['ice'] ?? '',
                    'ice_name'     => $row['ice'] ?: 'Tiêu chuẩn',
                    'toppings'     => $toppings,
                    'unit_price'   => $price,
                    'total_price'  => $price,
                    'quantity'     => max(1, (int)$row['quantity']),
                ];
            }
        } catch (Throwable $e) {
            // Giữ Session trống an toàn nếu DB gặp sự cố
        }

        return $_SESSION['cart'];
    }

    public function addToSession(array $item): string
    {
        $this->getSessionItems();
        $cartId = (string)$item['cart_id'];
        if (isset($_SESSION['cart'][$cartId])) {
            $_SESSION['cart'][$cartId]['quantity'] += (int)$item['quantity'];
        } else {
            $_SESSION['cart'][$cartId] = $item;
        }

        try {
            $token = $this->getCartToken();
            $customerId = $this->getCustomerId();
            $qty = (int)$_SESSION['cart'][$cartId]['quantity'];
            $price = (float)($item['total_price'] ?? ($item['unit_price'] ?? 0));

            $existing = $this->db->fetchOne(
                "SELECT id FROM cart_items WHERE cart_key = ? AND (cart_token = ? OR (? IS NOT NULL AND customer_id = ?)) LIMIT 1",
                [$cartId, $token, $customerId, $customerId]
            );

            if ($existing) {
                $this->db->execute(
                    "UPDATE cart_items SET quantity = ?, total_price = ?, customer_id = COALESCE(customer_id, ?) WHERE id = ?",
                    [$qty, $price, $customerId, (int)$existing['id']]
                );
            } else {
                $toppingsJson = json_encode($item['toppings'] ?? [], JSON_UNESCAPED_UNICODE);
                $this->db->execute(
                    "INSERT INTO cart_items (customer_id, cart_token, cart_key, product_id, name, image, size, sugar, ice, temperature, toppings, total_price, quantity, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [
                        $customerId,
                        $token,
                        $cartId,
                        (int)$item['product_id'],
                        (string)($item['name'] ?? ''),
                        $item['image'] ?? null,
                        $item['size'] ?? null,
                        (string)($item['sugar'] ?? ''),
                        (string)($item['ice'] ?? ''),
                        (string)($item['temperature'] ?? 'cold'),
                        $toppingsJson,
                        $price,
                        $qty,
                    ]
                );
            }
        } catch (Throwable $e) {
            // Session vẫn giữ dữ liệu nếu DB lỗi
        }

        return $cartId;
    }

    public function updateSessionQuantity(string $cartId, int $quantity): bool
    {
        $this->getSessionItems();
        if (!isset($_SESSION['cart'][$cartId])) {
            return false;
        }

        if ($quantity <= 0) {
            unset($_SESSION['cart'][$cartId]);
        } else {
            $_SESSION['cart'][$cartId]['quantity'] = $quantity;
        }

        try {
            $token = $this->getCartToken();
            $customerId = $this->getCustomerId();
            if ($quantity <= 0) {
                $this->db->execute(
                    "DELETE FROM cart_items WHERE cart_key = ? AND (cart_token = ? OR (? IS NOT NULL AND customer_id = ?))",
                    [$cartId, $token, $customerId, $customerId]
                );
            } else {
                $this->db->execute(
                    "UPDATE cart_items SET quantity = ? WHERE cart_key = ? AND (cart_token = ? OR (? IS NOT NULL AND customer_id = ?))",
                    [$quantity, $cartId, $token, $customerId, $customerId]
                );
            }
        } catch (Throwable $e) {
        }

        return true;
    }

    public function removeFromSession(string $cartId): void
    {
        $this->getSessionItems();
        if ($cartId !== '' && isset($_SESSION['cart'][$cartId])) {
            unset($_SESSION['cart'][$cartId]);
        }
        if ($cartId !== '') {
            try {
                $token = $this->getCartToken();
                $customerId = $this->getCustomerId();
                $this->db->execute(
                    "DELETE FROM cart_items WHERE cart_key = ? AND (cart_token = ? OR (? IS NOT NULL AND customer_id = ?))",
                    [$cartId, $token, $customerId, $customerId]
                );
            } catch (Throwable $e) {
            }
        }
    }

    public function clearSession(): void
    {
        $_SESSION['cart'] = [];
        try {
            $token = $this->getCartToken();
            $customerId = $this->getCustomerId();
            $this->db->execute(
                "DELETE FROM cart_items WHERE cart_token = ? OR (? IS NOT NULL AND customer_id = ?)",
                [$token, $customerId, $customerId]
            );
        } catch (Throwable $e) {
        }
    }

    public function getSessionCount(): int
    {
        $count = 0;
        foreach ($this->getSessionItems() as $it) {
            $count += (int)($it['quantity'] ?? 1);
        }
        return $count;
    }

    public function getSessionSubtotal(): float
    {
        $subtotal = 0.0;
        foreach ($this->getSessionItems() as $item) {
            $price = (float)($item['total_price'] ?? ($item['unit_price'] ?? 0));
            $qty = (int)($item['quantity'] ?? 1);
            $subtotal += $price * $qty;
        }
        return $subtotal;
    }
}
