<?php
/**
 * Helper functions for rider messaging notifications.
 */

if (!function_exists('getRiderUnreadMessages')) {
    /**
     * Return total unread messages for rider conversations.
     *
     * @param mysqli|null $conn
     * @param int|null $riderId
     * @return int
     */
    function getRiderUnreadMessages($conn, $riderId)
    {
        if (!$conn || !$riderId || ($conn instanceof mysqli && $conn->connect_errno)) {
            return 0;
        }

        $sql = "
            SELECT COUNT(*) AS total_unread
            FROM messages m
            INNER JOIN conversations c ON m.conversation_id = c.id
            WHERE c.rider_id = ?
              AND m.sender_id != ?
              AND (m.read_at IS NULL OR m.read_at = '')
        ";

        try {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return 0;
            }

            $stmt->bind_param('ii', $riderId, $riderId);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && ($row = $result->fetch_assoc())) {
                $total = intval($row['total_unread'] ?? 0);
                $stmt->close();
                return $total;
            }

            $stmt->close();
            return 0;
        } catch (Throwable $e) {
            return 0;
        }
    }
}


