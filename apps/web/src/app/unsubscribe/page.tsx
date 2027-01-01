import { Suspense } from 'react'
import Unsubscribe from '@/views/Unsubscribe'

export default function Page() {
  return (
    <Suspense fallback={null}>
      <Unsubscribe />
    </Suspense>
  )
}
