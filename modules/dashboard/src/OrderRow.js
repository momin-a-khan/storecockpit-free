// One tappable order row, shared by the dashboard (phones) and the order list.

import { Badge } from '@storecockpit/app';

export function OrderRow( { order } ) {
	return (
		<a className="stcp-row stcp-row--link" href={ '#/orders/' + order.id }>
			<div className="stcp-row__main">
				<div className="stcp-row__title">
					{ '#' + order.number + ' · ' + order.customer }
				</div>
				<div className="stcp-muted">{ order.date }</div>
				{ ( order.tags || [] ).length > 0 && (
					<div className="stcp-tags">
						{ order.tags.map( ( tag, i ) => (
							<span key={ i } title={ tag.title }>
								<Badge tone={ tag.tone }>{ tag.label }</Badge>
							</span>
						) ) }
					</div>
				) }
			</div>
			<div className="stcp-row__end">
				<strong>{ order.total }</strong>
				<Badge status={ order.status }>{ order.status_label }</Badge>
			</div>
		</a>
	);
}
