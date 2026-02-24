# Crypto Balance Module

Модуль учёта крипто-баланса на Laravel с поддержкой зачислений, списаний, выводов и асинхронной обработки блокчейн-транзакций.

## Возможности

- **Зачисление** — credit через LedgerService или webhook депозитов
- **Списание** — debit (выводы, платежи, комиссии)
- **Переводы** — transfer между кошельками
- **Идемпотентность** — защита от дублирования по idempotency_key
- **Race conditions** — блокировка строк (SELECT FOR UPDATE)
- **Асинхронность** — Jobs для подтверждения депозитов и обработки выводов

## API Endpoints

### Требуют аутентификации (Bearer token)

| Метод | Endpoint | Описание |
|-------|----------|----------|
| GET | /api/wallets | Список кошельков |
| POST | /api/wallets | Создать/получить кошелёк по валюте |
| GET | /api/wallets/{id} | Детали кошелька с транзакциями |
| POST | /api/wallets/{id}/withdraw | Запросить вывод |

### Webhook (без аутентификации)

| Метод | Endpoint | Описание |
|-------|----------|----------|
| POST | /api/webhooks/deposit | Уведомление о депозите (user_id, currency, tx_hash, amount, confirmations) |

## Использование LedgerService

```php
use App\Services\LedgerService;
use App\Enums\TransactionType;

$ledger = app(LedgerService::class);

// Зачисление
$ledger->credit(
    walletId: $wallet->id,
    amount: '0.005',
    type: TransactionType::Deposit,
    idempotencyKey: 'deposit-' . $txHash,
    externalRef: $txHash,
    metadata: ['confirmations' => 6]
);

// Списание
$ledger->debit(
    walletId: $wallet->id,
    amount: '0.001',
    type: TransactionType::Withdrawal,
    idempotencyKey: 'withdraw-' . $requestId,
    metadata: ['address' => $address]
);

// Перевод
[$debit, $credit] = $ledger->transfer(
    fromWalletId: $wallet1->id,
    toWalletId: $wallet2->id,
    amount: '1',
    idempotencyKey: 'transfer-' . $orderId
);
```

## Запуск

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Для обработки очередей (депозиты, выводы):

```bash
php artisan queue:work
```

## Тесты

```bash
php artisan test
```

## Конфигурация

Замените `StubBlockchainClient` на реальную реализацию `BlockchainClientInterface` в `AppServiceProvider` для интеграции с блокчейн API.
