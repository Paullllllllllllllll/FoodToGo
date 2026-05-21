# Customer Order Flow - Sequence Diagram

```mermaid
sequenceDiagram
    actor Customer
    participant Menu
    participant Cart
    participant Checkout
    participant Payment
    participant Success as Order Success
    database DB as Database

    Customer->>Menu: Browse Menu
    Menu->>DB: Get Items
    DB-->>Menu: Return Items
    Menu-->>Customer: Display Menu

    Customer->>Menu: Add to Cart
    Menu->>Menu: Save Cart
    Menu-->>Customer: Item Added

    Customer->>Cart: View Cart
    Cart->>Cart: Read Cart
    Cart-->>Customer: Show Cart

    Customer->>Cart: Checkout
    Cart->>Checkout: Redirect
    Checkout-->>Customer: Checkout Form

    Customer->>Checkout: Submit Order
    Checkout->>DB: Create Order
    Checkout->>DB: Update Stock

    alt COD Payment
        Checkout->>DB: Set Status
        Checkout->>Success: Redirect
    else PayMongo Payment
        Checkout->>Payment: Create Session
        Payment->>Payment: Process Payment
        Payment->>Success: Redirect
        Success->>DB: Update Status
    end

    Success->>DB: Get Order
    DB-->>Success: Order Data
    Success-->>Customer: Show Confirmation
```
