---
paths:
  - 'app/**'
---

# App

## Share holdings are net of returns and reversals
member_share_transactions has purchase, return and reversal rows (all positive quantities). Count shares with the holdings() scope and MemberShareTransaction::signed(), never by filtering on 'purchase' alone. Month-by-month history also excludes share-out returns (whereNull member_share_out_id).

## Share-out settlements are not cash
Loan repayments, fine payments and share returns with a member_share_out_id move no money: exclude them from cash reports (cash leaves only as share_out_payments). Money maths uses integer cents via App\Support\Money.
