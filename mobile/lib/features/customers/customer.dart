class Customer {
  const Customer({required this.id, required this.name, this.mobile, this.email, this.state, this.isWalkIn = false});

  final int id;
  final String name;
  final String? mobile;
  final String? email;
  final String? state;
  final bool isWalkIn;

  factory Customer.fromJson(Map<String, dynamic> json) => Customer(
        id: json['id'] as int,
        name: json['name'] as String,
        mobile: json['mobile'] as String?,
        email: json['email'] as String?,
        state: json['state'] as String?,
        isWalkIn: json['is_walk_in'] as bool? ?? false,
      );

  String get subtitle => [mobile, email, state].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
}
